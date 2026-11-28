<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesEndpoint;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Http\Session;
use Redaxo\Core\Security\BackendLogin;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Security\Login;
use Redaxo\Core\Security\User;
use Redaxo\Core\Security\UserSession;

use function array_diff_key;
use function array_flip;
use function array_map;
use function array_reverse;
use function base64_encode;
use function bin2hex;
use function hash;
use function hash_equals;
use function parse_url;
use function preg_match;
use function random_bytes;
use function rtrim;
use function session_id;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtr;
use function time;

use const PHP_URL_HOST;

/**
 * One backend login for all domains of the installation (port of FriendsOfREDAXO/domain_sso): after logging in on one
 * domain the backend sends the browser once through all other domains and back – each redeems a one-time ticket and
 * gets its own regular backend session. Logging out ends the sessions on all domains.
 *
 *  - Top-level redirects only: no iframes, no third-party cookies (works in Safari and with blocked cookies)
 *  - Tickets: 256 bits of randomness, stored only as SHA-256 hash, valid for TTL seconds and only once, bound to user
 *    and target domain; the next target lies on the server (no open redirect)
 *  - Only domains of this installation (primary and variant), only https (local hosts also with http)
 *  - Session ID regenerated when redeeming (session fixation), inactive users are not logged in, impersonation is
 *    never shared
 *
 * For other addons (fluid, quickbar, info center …): Sso::domains() lists the domains with login state and switch
 * address – switching logs in on the target domain on demand and opens the page there.
 */
final class Sso
{
    public const string TOKEN_TABLE = 'rex_routes_sso_token';
    public const string SESSION_TABLE = 'rex_routes_sso_session';
    public const string PARAM = 'routes_sso';
    public const string SWITCH_PATH = '/_routes/sso';

    /** Validity of a ticket (seconds) */
    public const int TTL = 60;

    private const string THROTTLE = 'routes_sso_last_sync';

    public static function enabled(): bool
    {
        return Router::config()->enabled && Router::config()->sso && [] !== self::hosts();
    }

    /**
     * Participating hosts: primary and variant domains (no aliases) => base address.
     *
     * @return array<string, string>
     */
    public static function hosts(): array
    {
        $out = [];
        foreach (Sites::domains() as $d) {
            if (DomainRole::Alias !== $d->role) {
                $out[$d->host] = ($d->https || !Sites::isLocal($d->host) ? 'https' : self::scheme()) . '://' . $d->host . Router::base() . '/';
            }
        }

        return $out;
    }

    /**
     * Domains for a domain switch: website, language, address of the website and of the backend, logged in there,
     * current domain, switch address (logs in on demand and opens the same path there).
     *
     * @return list<array{host: string, site: string, siteName: string, languages: list<int>, role: string, url: string, backend: string, switch: string, loggedIn: bool, current: bool}>
     */
    public static function domains(?User $user = null): array
    {
        $user ??= Core::getUser() ?? BackendLogin::createUser();
        $current = self::currentHost();
        $live = null !== $user && '' !== ($sid = (string) session_id()) && null !== ($group = self::groupOf($sid)) ? array_flip(self::liveHosts($group)) : [];
        $out = [];
        foreach (Sites::domains() as $d) {
            if (DomainRole::Alias === $d->role) {
                continue;
            }
            $site = Sites::get($d->site) ?? Sites::main();
            $base = self::hosts()[$d->host] ?? '';
            $out[] = [
                'host' => $d->host, 'site' => $site->key, 'siteName' => '' !== $site->name ? $site->name : $site->key, 'languages' => $d->languages,
                'role' => $d->role->value, 'url' => $base, 'backend' => $base . Core::getProject()->backendDirectory . '/',
                'switch' => null !== $user && $d->host !== $current ? self::switchUrl($d->host) : $base,
                'loggedIn' => $d->host === $current ? null !== $user : isset($live[$d->host]), 'current' => $d->host === $current,
            ];
        }

        return $out;
    }

    /** Address that logs in on another domain and opens a path there (for logged-in users, with CSRF token) */
    public static function switchUrl(string $host, string $path = '/'): string
    {
        return Router::base() . self::SWITCH_PATH . '?' . http_build_query(['to' => $host, 'path' => $path] + CsrfToken::factory('routes_sso')->getUrlParams());
    }

    // ------------------------------------------------------------------ Backend: chain over all domains

    /** @internal After every backend page: missing sessions on other domains → redirect chain */
    #[AsExtension('PAGE_CHECKED', ExtensionLevel::Late)]
    public static function syncBackend(): void
    {
        $user = Core::getUser();
        if (!self::enabled() || null === $user || null !== Core::getImpersonator()) {
            return;
        }
        // only for normal page views – never for forms, Ajax, PJAX or API calls
        if ('get' !== Request::requestMethod() || Request::isXmlHttpRequest() || '' !== Request::request('rex-api-call', 'string', '') || '' !== (string) Request::server('HTTP_X_PJAX', 'string', '')) {
            return;
        }
        $current = self::currentHost();
        if (!self::secure($current) || (int) Session::start()->get(self::THROTTLE, 0) > time() - 60) {
            return;
        }
        $targets = self::hosts();
        if (!isset($targets[$current])) {
            return;   // backend on a non-participating domain: no chain (the way back would not be allowed)
        }
        unset($targets[$current]);
        $sid = (string) session_id();
        if ([] === $targets || '' === $sid) {
            return;
        }
        $group = self::groupOf($sid) ?? self::newGroup($sid, $user->id, $current);
        $missing = array_diff_key($targets, array_flip(self::liveHosts($group)));
        if ([] === $missing) {
            return;
        }
        Session::start()->set(self::THROTTLE, time());
        self::cleanup();
        // build the chain backwards: every ticket knows its next target on the server
        $next = self::currentUrl();
        foreach (array_reverse($missing, true) as $host => $base) {
            $next = $base . '?' . self::PARAM . '=' . self::ticket($user->id, $host, $next, $group);
        }
        Response::setHeader('Cache-Control', 'no-store');
        Response::sendRedirect($next);
    }

    /** @internal Logged out (?rex_logged_out=1): the session ID stays – end the sessions of its group on all domains */
    #[AsExtension('PACKAGES_INCLUDED')]
    public static function loggedOut(): void
    {
        if (!Core::isBackend() || !Request::get('rex_logged_out', 'bool', false) || '' === ($sid = (string) session_id())) {
            return;
        }
        if (null !== ($group = self::groupOf($sid))) {
            Sql::factory()->setQuery('DELETE s FROM rex_user_session s JOIN ' . self::SESSION_TABLE . ' g ON g.session_id = s.session_id WHERE g.group_key = ?', [$group]);
            Sql::factory()->setQuery('DELETE FROM ' . self::SESSION_TABLE . ' WHERE group_key = ?', [$group]);
        }
    }

    /**
     * @internal New session ID (e.g. after elevating rights): keep the group membership
     *
     * @param ExtensionPoint<null> $ep
     */
    #[AsExtension('SESSION_REGENERATED')]
    public static function regenerated(ExtensionPoint $ep): void
    {
        $previous = (string) $ep->getParam('previous_id');
        $new = (string) $ep->getParam('new_id');
        if ('' !== $previous && '' !== $new && $previous !== $new) {
            Sql::factory()->setQuery('UPDATE ' . self::SESSION_TABLE . ' SET session_id = ? WHERE session_id = ?', [$new, $previous]);
        }
    }

    // ------------------------------------------------------------------ Frontend: redeem and switch

    /** @internal Redeem a ticket (?routes_sso=…), log in and go on to the next target */
    #[AsExtension('PACKAGES_INCLUDED', ExtensionLevel::Early)]
    public static function redeem(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest() || '' === ($token = Request::get(self::PARAM, 'string', ''))) {
            return;
        }
        Response::setHeader('Cache-Control', 'no-store');
        Response::setHeader('Referrer-Policy', 'no-referrer');
        $host = self::currentHost();
        $fallback = (self::hosts()[$host] ?? Router::absolute('/'));
        $data = self::redeemTicket($token, $host);
        if (null === $data) {
            Response::sendRedirect($fallback);
        }
        if ($data['valid'] && self::enabled() && self::secure($host) && isset(self::hosts()[$host])) {
            self::login($data['user_id'], $data['group_key'], $host);
        }
        Response::sendRedirect(self::allowed($data['next_url']) ? $data['next_url'] : $fallback);
    }

    /** @internal Switch to another domain: ticket for it, then the path there */
    #[AsRoutesEndpoint(self::SWITCH_PATH, early: true)]
    public static function switchTo(): void
    {
        $user = BackendLogin::createUser();
        $to = Sites::host(Request::get('to', 'string', ''));
        $base = self::hosts()[$to] ?? null;
        $path = '/' . ltrim(Request::get('path', 'string', '/'), '/');
        if (null === $user || null === $base || !self::enabled() || !CsrfToken::factory('routes_sso')->isValid() || str_starts_with($path, '//')) {
            Response::sendRedirect(null !== $base ? $base : Router::absolute('/'));
        }
        $sid = (string) session_id();
        $group = ('' !== $sid ? self::groupOf($sid) : null) ?? self::newGroup($sid, $user->id, self::currentHost());
        $target = rtrim($base, '/') . (str_starts_with($path, Router::base() . '/') ? substr($path, strlen(Router::base())) : $path);
        Response::setHeader('Cache-Control', 'no-store');
        Response::sendRedirect($base . '?' . self::PARAM . '=' . self::ticket($user->id, $to, $target, $group));
    }

    private static function login(int $userId, string $group, string $host): void
    {
        $user = User::get($userId);
        if (null === $user || 1 !== (int) $user->getValue('status')) {
            return;
        }
        Session::start();
        $login = new BackendLogin();
        $duration = BackendLogin::getSessionPolicy()->duration;
        $already = (int) $login->getSessionVar(Login::SESSION_USER_ID, 0) === $userId && (int) $login->getSessionVar(Login::SESSION_LAST_ACTIVITY, 0) > time() - $duration;
        if (!$already) {
            Login::regenerateSessionId();   // protection against session fixation
            $login->setSessionVar(Login::SESSION_USER_ID, $userId);
            $login->setSessionVar(Login::SESSION_PASSWORD, $user->password);
            $login->setSessionVar(Login::SESSION_START_TIME, time());
            $login->setSessionVar(Login::SESSION_LAST_ACTIVITY, time());
            $login->setSessionVar(BackendLogin::SESSION_STAY_LOGGED_IN, false);
        }
        // REDAXO accepts a backend session only with its row in rex_user_session
        UserSession::getInstance()->storeCurrentSession($login);
        self::join((string) session_id(), $group, $userId, $host);
    }

    // ------------------------------------------------------------------ Tickets and groups

    private static function ticket(int $userId, string $host, string $next, string $group): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        Sql::factory()->setTable(self::TOKEN_TABLE)->setValues([
            'token_hash' => hash('sha256', $token), 'user_id' => $userId, 'host' => strtolower($host), 'next_url' => $next, 'group_key' => $group,
            'created' => Sql::datetime(), 'expires' => Sql::datetime(time() + self::TTL),
        ])->insert();

        return $token;
    }

    /** @return array{user_id: int, next_url: string, group_key: string, valid: bool}|null */
    private static function redeemTicket(string $token, string $host): ?array
    {
        if (!preg_match('~^[A-Za-z0-9_-]{40,64}$~', $token)) {
            return null;
        }
        $hash = hash('sha256', $token);
        $sql = Sql::factory();
        $row = $sql->getArray('SELECT user_id, host, next_url, group_key FROM ' . self::TOKEN_TABLE . ' WHERE token_hash = ?', [$hash])[0] ?? null;
        if (null === $row) {
            return null;
        }
        // mark as used atomically – parallel requests win only once
        $sql->setQuery('UPDATE ' . self::TOKEN_TABLE . ' SET used = ? WHERE token_hash = ? AND used IS NULL AND expires >= ?', [Sql::datetime(), $hash, Sql::datetime()]);

        return ['user_id' => (int) $row['user_id'], 'next_url' => (string) $row['next_url'], 'group_key' => (string) $row['group_key'],
            'valid' => 1 === $sql->getRows() && hash_equals((string) $row['host'], strtolower($host))];
    }

    private static function groupOf(string $sessionId): ?string
    {
        $g = Sql::factory()->getArray('SELECT group_key FROM ' . self::SESSION_TABLE . ' WHERE session_id = ?', [$sessionId])[0]['group_key'] ?? null;

        return null !== $g ? (string) $g : null;
    }

    private static function newGroup(string $sessionId, int $userId, string $host): string
    {
        $group = bin2hex(random_bytes(16));
        if ('' !== $sessionId) {
            self::join($sessionId, $group, $userId, $host);
        }

        return $group;
    }

    private static function join(string $sessionId, string $group, int $userId, string $host): void
    {
        Sql::factory()->setTable(self::SESSION_TABLE)->setValues(['session_id' => $sessionId, 'group_key' => $group, 'user_id' => $userId,
            'host' => strtolower($host), 'created' => Sql::datetime()])->insertOrUpdate();
    }

    /** @return list<string> hosts with a valid backend session in the group */
    private static function liveHosts(string $group): array
    {
        $rows = Sql::factory()->getArray('SELECT DISTINCT g.host FROM ' . self::SESSION_TABLE . ' g JOIN rex_user_session s ON s.session_id = g.session_id
            WHERE g.group_key = ? AND UNIX_TIMESTAMP(s.last_activity) >= ?', [$group, time() - BackendLogin::getSessionPolicy()->duration + 60]);

        return array_map(static fn (array $r): string => (string) $r['host'], $rows);
    }

    private static function cleanup(): void
    {
        Sql::factory()->setQuery('DELETE FROM ' . self::TOKEN_TABLE . ' WHERE expires < ?', [Sql::datetime(time() - 3600)]);
        Sql::factory()->setQuery('DELETE g FROM ' . self::SESSION_TABLE . ' g LEFT JOIN rex_user_session s ON s.session_id = g.session_id
            WHERE s.session_id IS NULL AND g.created < ?', [Sql::datetime(time() - 600)]);
    }

    // ------------------------------------------------------------------ Helpers

    /** Only addresses on participating domains (no open redirect) */
    private static function allowed(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return '' !== $host && isset(self::hosts()[$host]) && 1 === preg_match('~^https?://~i', $url);
    }

    /** https – or a local host (development) */
    private static function secure(string $host): bool
    {
        return Request::isHttps() || Sites::isLocal($host);
    }

    private static function currentHost(): string
    {
        return Core::hasRequest() ? Sites::host(Core::getRequest()->getHost()) : '';
    }

    private static function scheme(): string
    {
        return Request::isHttps() ? 'https' : 'http';
    }

    private static function currentUrl(): string
    {
        return self::scheme() . '://' . self::currentHost() . (string) Request::server('REQUEST_URI', 'string', '/');
    }
}
