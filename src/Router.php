<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesEndpoint;
use Klxm\Routes\ExtensionPoint\NotFound;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ExtensionPoint as ContentEp;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\ExtensionPoint as LanguageEp;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\BackendLogin;
use Throwable;

use function array_diff_key;
use function array_intersect;
use function array_keys;
use function array_pad;
use function explode;
use function header;
use function http_build_query;
use function in_array;
use function is_callable;
use function is_int;
use function is_string;
use function ltrim;
use function parse_str;
use function parse_url;
use function preg_match;
use function preg_replace_callback;
use function rawurldecode;
use function rawurlencode;
use function rtrim;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strrpos;
use function strtolower;
use function substr;
use function trim;

use const PHP_URL_HOST;
use const PHP_URL_PATH;
use const PHP_URL_QUERY;

/**
 * Clean URLs for REDAXO 6: websites and domains ({@see Sites}), stored paths of pages ({@see Routes}), entries of
 * sources ({@see RouteSource}), page settings ({@see Pages}), redirects and 404 log ({@see Redirects}), sitemap.xml,
 * robots.txt, llms.txt and the page head ({@see Seo\Head}).
 *
 * Configuration in the project (Project::configure()), everything else comes from classes or the interface:
 *
 *     Router::$config = new RoutingConfig(format: UrlFormat::html());
 *
 * Extending:
 *   #[AsRoutesSite] + SiteDefinition                          websites with their domains in code
 *   #[AsRoutesSource] + RouteSource/TableSource          entries with their own address (stored, sitemap, meta)
 *   #[AsRoutesEndpoint('/pfad')] on a static method           own addresses before the pages (or Router::endpoint())
 *   #[AsRoutesLinkScheme('name')] + LinkScheme                own link schemes for redirects, canonical and editors
 *   Router::resolver(fn (string $path, int $lang, array $query, Site $site): ?RouteMatch)   dynamic addresses
 *   Router::gate(fn (string $path))                    before the page lookup
 *   Router::onPage(fn (int $id, int $lang, array $query))   page found (e.g. redirect old parameters)
 *   Router::keep('param', …)                           parameters for which ?article_id=… is not redirected
 *   Extension Points: RoutesRebuilt, SitemapEntries, RobotsTxt, LlmsTxt, ArticleMeta, PageMetaResolved, NotFound …
 *
 * Request flow (PACKAGES_INCLUDED, early – all addons are loaded): early endpoints · alias → 301 primary domain ·
 * https → 301 · website and language · endpoints (sitemap.xml, robots.txt, llms.txt …) · gates · old ?article_id=… →
 * 301 · strip suffix (.md → Markdown version) · path → page, entry or resolver · page as redirect · other spelling than
 * the canonical address → 301 · redirects of the website, then of all websites · otherwise the website's 404 page.
 * Offline pages only with backend login.
 */
final class Router
{
    /** Settings of the project (Project::configure()); null = defaults */
    public static ?RoutingConfig $config = null;

    private static ?RoutingConfig $defaults = null;

    /** Parameters for which an ?article_id request stays as it is (API, working version, Media Manager; more via keep()) */
    private static array $keep = ['rex-api-call', 'rex_version', 'rex_history_date', 'rex_media_type', 'rex_media_file'];

    /** @var list<array{match: string|callable, handler: callable, early: bool}> */
    private static array $endpoints = [];

    /** @var list<array{match: string|callable, handler: callable, early: bool}>|null found via #[AsRoutesEndpoint] */
    private static ?array $discovered = null;

    /** @var list<callable(string): void> */
    private static array $gates = [];

    /** @var list<callable> */
    private static array $resolvers = [];

    /** @var list<callable(int, int, array): void> */
    private static array $pageHooks = [];

    private static ?Site $site = null;
    private static ?Domain $domain = null;
    private static ?RouteMatch $current = null;
    private static bool $handled = false;
    private static bool $markdown = false;
    /** Only GET/HEAD are redirected – never an editor's POST to clean URLs */
    private static bool $canRedirect = true;

    public static function config(): RoutingConfig
    {
        return self::$config ?? self::$defaults ??= new RoutingConfig();
    }

    /**
     * Default configuration of an addon (e.g. chosen in its interface) – used only while the project sets no
     * Router::$config. Priority: project › addon › built-in defaults.
     */
    public static function defaults(?RoutingConfig $config): void
    {
        self::$defaults = $config;
    }

    /** Does the project set the configuration in code? Interfaces then show it read-only. */
    public static function configuredByProject(): bool
    {
        return null !== self::$config;
    }

    // ------------------------------------------------------------------ Registering components

    /**
     * Own address answered before the pages (like #[AsRoutesEndpoint]). $match: exact path ("/live"), prefix with "*"
     * ("/proxy/*", the rest goes to the handler) or fn (string $path): bool. $handler(string $path, string $rest) ends
     * the request itself. early: even before redirecting alias domains (services like SSE, MCP).
     */
    public static function endpoint(string|callable $match, callable $handler, bool $early = false): void
    {
        self::$endpoints[] = ['match' => $match, 'handler' => $handler, 'early' => $early];
    }

    public static function gate(callable $gate): void
    {
        self::$gates[] = $gate;
    }

    /** Dynamic addresses (not stored): fn (string $path, int $lang, array $query, Site $site): ?RouteMatch */
    public static function resolver(callable $resolver): void
    {
        self::$resolvers[] = $resolver;
    }

    public static function onPage(callable $hook): void
    {
        self::$pageHooks[] = $hook;
    }

    public static function keep(string ...$params): void
    {
        self::$keep = [...self::$keep, ...$params];
    }

    /** @return list<array{match: string|callable, handler: callable, early: bool}> */
    private static function allEndpoints(): array
    {
        if (null === self::$discovered) {
            self::$discovered = [];
            try {
                foreach (ClassDiscovery::getInstance()->discoverByMethodAttribute(AsRoutesEndpoint::class) as $e) {
                    if (!$e['isStatic']) {
                        continue;
                    }
                    /** @var AsRoutesEndpoint $a */
                    $a = $e['attribute'];
                    $match = null === $a->param ? $a->path : static fn (string $p): bool => null !== self::matches($a->path, $p) || (Core::hasRequest() && Core::getRequest()->query->has($a->param));
                    self::$discovered[] = ['match' => $match, 'handler' => [$e['class'], $e['method']], 'early' => $a->early];
                }
            } catch (Throwable) {
                // class discovery not available (setup)
            }
        }

        return [...self::$discovered, ...self::$endpoints];
    }

    /** Rest of the path after an endpoint's prefix ('' for an exact match) – null if it doesn't match */
    private static function matches(string|callable $match, string $path): ?string
    {
        if (is_callable($match) && !is_string($match)) {
            return $match($path) ? '' : null;
        }
        if (str_ends_with($match, '*')) {
            $prefix = substr($match, 0, -1);

            return str_starts_with($path . '/', $prefix) || str_starts_with($path, $prefix) ? (string) substr($path, strlen($prefix)) : null;
        }

        return $path === $match ? '' : null;
    }

    private static function runEndpoints(string $path, bool $early): void
    {
        foreach (self::allEndpoints() as $e) {
            if ($e['early'] === $early && null !== ($rest = self::matches($e['match'], $path))) {
                ($e['handler'])($path, $rest);
            }
        }
    }

    /** Is the path a registered endpoint? (e.g. so that a gate lets it pass) */
    public static function isEndpoint(string $path): bool
    {
        foreach (self::allEndpoints() as $e) {
            if (null !== self::matches($e['match'], $path)) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ Start

    /** In the frontend: asset, media and controller URLs from the base path (otherwise they break on /page/subpage) */
    public static function boot(): void
    {
        if (self::config()->enabled && Core::isFrontend() && Core::hasRequest()) {
            Url::init(new RootPathProvider(Core::getProject(), Core::getRequest()->getBasePath()));
        }
    }

    /** @internal Address → page, once all addons are loaded (their sources and endpoints are known then) */
    #[AsExtension('PACKAGES_INCLUDED', ExtensionLevel::Early)]
    public static function handleRequest(): void
    {
        if (self::$handled || !self::config()->enabled || !Core::isFrontend() || !Core::hasRequest()) {
            return;
        }
        self::$handled = true;
        self::resolve();
    }

    /** @internal Address of a page; without a path (null) the core address remains */
    #[AsExtension]
    public static function articleUrl(ContentEp\ArticleUrl $ep): ?string
    {
        if (!self::config()->enabled) {
            return null;
        }
        $url = self::url($ep->articleId, $ep->languageId, $ep->params);

        return '' !== $url ? $url : null;
    }

    /** @internal Structure or languages changed → rebuild paths (including automatic redirects) */
    #[AsExtension(ContentEp\ArticleAdded::class)]
    #[AsExtension(ContentEp\ArticleUpdated::class)]
    #[AsExtension(ContentEp\ArticleDeleted::class)]
    #[AsExtension(ContentEp\ArticleMoved::class)]
    #[AsExtension(ContentEp\ArticleCopied::class)]
    #[AsExtension(ContentEp\ArticleStatusChanged::class)]
    #[AsExtension(ContentEp\ArticleConvertedToCategory::class)]
    #[AsExtension(ContentEp\ArticleConvertedToStartArticle::class)]
    #[AsExtension(ContentEp\CategoryAdded::class)]
    #[AsExtension(ContentEp\CategoryUpdated::class)]
    #[AsExtension(ContentEp\CategoryDeleted::class)]
    #[AsExtension(ContentEp\CategoryMoved::class)]
    #[AsExtension(ContentEp\CategoryStatusChanged::class)]
    #[AsExtension(ContentEp\CategoryConvertedToArticle::class)]
    #[AsExtension(LanguageEp\LanguageAdded::class)]
    #[AsExtension(LanguageEp\LanguageUpdated::class)]
    #[AsExtension(LanguageEp\LanguageDeleted::class)]
    public static function structureChanged(): void
    {
        if (self::config()->enabled) {
            Routes::rebuild();
        }
    }

    // ------------------------------------------------------------------ Resolving

    private static function resolve(): void
    {
        $r = Core::getRequest();
        $host = Sites::host($r->getHost());
        $raw = rawurldecode($r->getPathInfo());
        $path = '/' . trim($raw, '/');
        if ('/index.php' === $path) {
            $path = $raw = '/';
        }
        // early endpoints (services like SSE, MCP)
        self::runEndpoints($path, true);
        $query = $r->query->all();
        self::$canRedirect = in_array($r->getMethod(), ['GET', 'HEAD'], true);
        $domain = Sites::forHost($host);
        $local = Sites::isLocal($host);

        // alias → primary domain of its website (path and query stay)
        if (DomainRole::Alias === $domain?->role && !$local) {
            $site = Sites::get($domain->site) ?? Sites::main();
            $primary = Sites::primary($site, $site->defaultLanguage()) ?? Sites::primary(Sites::main());
            if (null !== $primary && $primary->host !== $host) {
                self::redirect(self::scheme($primary) . '://' . $primary->host . $r->getRequestUri(), 301);
            }
        }
        if (null !== $domain && $domain->https && !$r->isSecure() && !$local) {
            self::redirect('https://' . $domain->host . $r->getRequestUri(), 301);
        }
        self::$domain = DomainRole::Alias === $domain?->role ? null : $domain;
        $site = self::$site = null !== $domain ? Sites::get($domain->site) ?? Sites::main() : Sites::main();

        // endpoints (sitemap.xml, robots.txt, llms.txt, components) and gates
        self::runEndpoints($path, false);
        foreach (self::$gates as $gate) {
            $gate($path);
        }

        // ?article_id=…: editor, API, media stay; plain requests → clean URL (301)
        if (isset($query['article_id']) || isset($query['rex_media_type']) || isset($query['rex-api-call'])) {
            if ('/' === $path && isset($query['article_id']) && 'GET' === $r->getMethod() && !array_intersect(self::$keep, array_keys($query))) {
                $id = (int) $query['article_id'];
                $lang = (int) ($query['language'] ?? Language::getStartId());
                unset($query['article_id'], $query['language']);
                if (Article::get($id, $lang) && '' !== ($to = self::url($id, $lang, $query))) {
                    self::redirect(self::absolute($to), 301);
                }
            }
            if ('/' === $path) {
                return;
            }
        }

        [$lang, $rest] = Sites::splitLanguage($path, $site, self::$domain);
        if (!$site->hasLanguage($lang)) {
            self::notFound($lang, Response::HTTP_NOT_FOUND);

            return;
        }
        // Markdown version: /seite.md
        if ($site->settings->markdown && str_ends_with(strtolower($rest), '.md') && strlen($rest) > 3) {
            $rest = substr($rest, 0, -3);
            $rest = (string) preg_replace('~(^|/)index$~', '', $rest);   // /index.md, /leistungen/index.md
            self::$markdown = true;
        }
        $key = self::config()->format->strip($rest);

        // a mirroring website shows pages of the main website below its start point
        $full = $key;
        $matchSite = $site;
        if ($site->mirror) {
            $matchSite = Sites::main();
            $base = (string) Routes::path($site->root, $lang);
            $full = '' === $key ? $base : ltrim($base . '/' . $key, '/');
        }

        $match = self::match($full, $lang, $matchSite, $query);
        if (null !== $match && $site->mirror && !self::inMirror($site, $match->articleId)) {
            // page outside the mirrored part → its own address
            self::redirect(self::absolute(self::url($match->articleId, $lang, $query)), 302);
        }
        if (null !== $match) {
            if (null === $match->entry && [] === $match->params && !self::$markdown && !BackendLogin::hasSession()
                && null !== ($to = Pages::redirect($match->articleId, $lang))) {
                self::redirect(self::absolute($to[0]), $to[1]);   // page as redirect
            }
            if (null === $match->entry && [] === $match->params && null !== Routes::forward($match->articleId, $lang) && !BackendLogin::hasSession()) {
                self::redirect(self::absolute(self::url($match->articleId, $lang, $query)), 302);   // category without its own page
            }
            // one address per page: other spelling, suffix, slash, language prefix, domain → canonical address
            $want = self::wanted($match, array_diff_key($query, $match->params));
            if ('' !== $want && !self::$markdown && self::pathOf($want) !== $raw) {
                self::redirect(self::absolute($want), 301, $match->cacheRedirect);
            }
            if (null === $match->entry && [] === $match->params) {
                foreach (self::$pageHooks as $hook) {
                    $hook($match->articleId, $lang, $query);
                }
            }
            self::select($match);

            return;
        }
        // natural address of a start page (/start) → "/"
        $home = self::home($site);
        if ('' !== $key && strtolower($key) === Routes::slug($home, $lang)) {
            self::redirect(self::absolute(self::url($home, $lang, $query)), 301);
        }
        // redirects (also for the spelling without suffix)
        $qs = (string) parse_url($r->getRequestUri(), PHP_URL_QUERY);
        $plain = '/' . ltrim(Sites::prefix($site, $lang, self::$domain) . '/' . $key, '/');
        $hit = Redirects::match($path, $qs, $site->key) ?? ($plain !== $path ? Redirects::match($plain, $qs, $site->key) : null);
        if (null !== $hit) {
            Redirects::hit((int) $hit['rule']['id']);
            if (410 === $hit['code']) {
                self::notFound($lang, '410 Gone');

                return;
            }
            self::redirect(self::absolute($hit['location']), $hit['code']);
        }
        Redirects::log404($path, $site->key);
        self::notFound($lang, Response::HTTP_NOT_FOUND);
    }

    /** Page, source entry or resolver result for a path of a website (without prefix and suffix) */
    private static function match(string $full, int $lang, Site $site, array $query): ?RouteMatch
    {
        $id = Routes::find($full, $lang, $site->key) ?? ('' !== $full ? Routes::findInsensitive($full, $lang, $site->key) : null);
        if (null !== $id) {
            return new RouteMatch($id, $lang);
        }
        if ('' === $full) {
            return null;
        }
        if (null !== ($e = Routes::findEntry($full, $lang, $site->key))) {
            return self::entryMatch($e);
        }
        if (null !== ($m = Routes::findSubPath($full, $lang, $site->key))) {
            return $m;
        }
        foreach (self::$resolvers as $resolver) {
            $m = $resolver($full, $lang, $query, $site);
            if ($m instanceof RouteMatch) {
                return $m;
            }
        }

        return null;
    }

    /** @internal */
    public static function entryMatch(RouteEntry $e, array $params = [], string $sub = ''): RouteMatch
    {
        $alternates = [];
        foreach (Routes::entryLanguages($e->source, $e->id) as $lang) {
            $alternates[$lang] = self::canonicalFor($e->source, $e->id, $lang) . ('' !== $sub ? '/' . $sub : '');
        }
        $url = self::urlFor($e->source, $e->id, $e->languageId);
        if ('' !== $sub && '' !== $url) {
            [$u, $q] = array_pad(explode('?', $url, 2), 2, '');
            $url = rtrim($u, '/') . '/' . $sub . ('' !== $q ? '?' . $q : '');
        }

        return new RouteMatch($e->articleId, $e->languageId, [...$e->params, ...$params], $url, true, null, $alternates, $e);
    }

    /** Canonical address of a match with the request's parameters */
    private static function wanted(RouteMatch $m, array $query): string
    {
        if (null === $m->url) {
            return self::url($m->articleId, $m->languageId, $query);
        }
        if ([] === $query) {
            return $m->url;
        }
        [$u, $q] = array_pad(explode('?', $m->url, 2), 2, '');
        parse_str($q, $own);

        return $u . '?' . http_build_query($query + $own);
    }

    /** Path of an address from the base path, as the request has it (another domain: never equal) */
    private static function pathOf(string $url): string
    {
        if (preg_match('~^https?://~i', $url) && strtolower((string) parse_url($url, PHP_URL_HOST)) !== Sites::host(Core::getRequest()->getHost())) {
            return "\0" . $url;
        }
        $p = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $base = self::base();

        return '' !== $base && str_starts_with($p, $base) ? (string) substr($p, strlen($base)) : $p;
    }

    private static function select(RouteMatch $m): void
    {
        $article = Article::get($m->articleId, $m->languageId);
        // offline: only with backend login (preview for editors); entries that no longer exist: 404
        if (!$article || (!$article->isOnline() && !BackendLogin::hasSession())
            || (null !== $m->entry && (!$m->entry->visibleAt(time()) || !(Sources::get($m->entry->source)?->exists($m->entry) ?? false)))) {
            self::notFound($m->languageId, Response::HTTP_NOT_FOUND);

            return;
        }
        if ([] !== $m->params) {
            $r = Core::getRequest();
            foreach ($m->params as $k => $v) {
                $r->query->set($k, (string) $v);
                $_GET[$k] = (string) $v;
            }
        }
        self::$current = $m;
        Article::setCurrentId($m->articleId);
        Language::setCurrentId($m->languageId);
    }

    private static function notFound(int $lang, string|int $status): void
    {
        self::$current = null;
        self::$markdown = false;
        $site = self::site();
        $id = null !== $site->notFound && Article::get($site->notFound, $lang) ? $site->notFound : Article::getNotfoundArticleId();
        $id = Extension::dispatch(new NotFound($id, $site, $lang, (string) $status));
        Article::setCurrentId(is_int($id) ? $id : Article::getNotfoundArticleId());
        Language::setCurrentId($lang);
        Response::setStatus((string) $status);
    }

    /** Match of the current request (page, source entry, resolver) – null on 404 or outside the frontend */
    public static function current(): ?RouteMatch
    {
        return self::$current;
    }

    /** Website of the current request (the main website outside the frontend) */
    public static function site(): Site
    {
        return self::$site ?? Sites::main();
    }

    /** Domain of the current request (null: unknown host or none configured) */
    public static function domain(): ?Domain
    {
        return self::$domain;
    }

    /** Was the Markdown version of the page requested (/seite.md)? */
    public static function markdown(): bool
    {
        return self::$markdown;
    }

    /** Language prefix of an address on the current website and domain: '' or e.g. '/en' */
    public static function prefix(int $languageId): string
    {
        return Sites::prefix(self::site(), $languageId, self::$domain);
    }

    /**
     * Language and rest of a path on the current website and domain.
     *
     * @return array{0: int, 1: string}
     */
    public static function splitLanguage(string $path): array
    {
        return Sites::splitLanguage($path, self::site(), self::$domain);
    }

    /** Start page of a website */
    public static function home(Site $site): int
    {
        return $site->isMain() || $site->root < 1 ? Article::getSiteStartArticleId() : $site->root;
    }

    // ------------------------------------------------------------------ Addresses

    /**
     * Address of a page: relative on the current domain, absolute to another one (other website, language with its own
     * domain) and outside a request. '' = no stored address (core default index.php?article_id=…).
     */
    public static function url(int $id, int $languageId, array $params = []): string
    {
        $languageId = $languageId ?: Language::getCurrentId();
        for ($hops = 0; $hops < 5 && null !== ($to = Routes::forward($id, $languageId)); ++$hops) {
            $id = $to;   // „Kategorien überspringen“
        }
        $path = Routes::path($id, $languageId);

        return null === $path ? '' : self::build($id, $path, Routes::isCategory($id, $languageId), $languageId, $params, Routes::site($id, $languageId));
    }

    /**
     * Internal address in the language of the context: a path of a page or entry in another language
     * (e.g. „/news“ on an English page) becomes the address of the same page in $languageId („/en/news“).
     * Anything else stays unchanged: external addresses, unknown paths, addresses already in that language.
     * Query and anchor stay.
     */
    public static function localize(string $href, ?int $languageId = null): string
    {
        if (!str_starts_with($href, '/') || str_starts_with($href, '//')) {
            return $href;
        }
        $target = $languageId ?: Language::getCurrentId();
        $cut = strcspn($href, '?#');
        $path = '/' . trim(rawurldecode(substr($href, 0, $cut)), '/');
        $tail = substr($href, $cut);
        try {
            $site = self::site();
            [$lang, $rest] = Sites::splitLanguage($path, $site, self::$domain);
            if ($lang === $target) {
                return $href;
            }
            $key = self::config()->format->strip($rest);
            $id = Routes::find($key, $lang, $site->key) ?? ('' !== $key ? Routes::findInsensitive($key, $lang, $site->key) : null);
            if (null !== $id) {
                $url = self::url($id, $target);
            } elseif ('' !== $key && null !== ($e = Routes::findEntry($key, $lang, $site->key))) {
                $url = self::urlFor($e->source, $e->id, $target);
            } else {
                return $href;
            }
        } catch (Throwable) {
            return $href;
        }

        return '' !== $url ? $url . $tail : $href;
    }

    /** Address of a source entry ('' = none) */
    public static function urlFor(string $source, string|int $id, ?int $languageId = null, array $params = []): string
    {
        $languageId = $languageId ?: Language::getCurrentId();
        $path = Routes::entryPath($source, (string) $id, $languageId);
        $article = null !== $path ? Routes::entryArticle($source, (string) $id, $languageId) : null;

        return null === $article ? '' : self::build($article, $path, false, $languageId, $params, Routes::entrySite($source, (string) $id, $languageId));
    }

    /** Address from a path of a website (without prefix and suffix) and the page it belongs to */
    private static function build(int $articleId, string $path, bool $category, int $languageId, array $params, ?string $siteKey): string
    {
        $fmt = self::config()->format;
        $query = $params ? '?' . http_build_query($params) : '';
        $site = Sites::get($siteKey ?? Site::MAIN) ?? Sites::main();
        $suffix = static fn (string $p): string => '' === $p ? '/' : '/' . $fmt->append($p, $category);
        $request = Core::hasRequest() && !Core::isBackend();
        $here = $request ? self::$domain : null;

        // on a mirroring website its part of the main website stays on its domain
        $current = self::$site;
        if ($request && null !== $current && $current->mirror && $site->isMain() && self::inMirror($current, $articleId)) {
            $base = (string) Routes::path($current->root, $languageId);
            $rel = $path === $base ? '' : ltrim((string) substr($path, strlen($base)), '/');

            return self::base() . Sites::prefix($current, $languageId, $here) . $suffix($rel) . $query;
        }

        $target = Sites::primary($site, $languageId);
        if ($request && self::servedHere($site, $languageId, $here, $target)) {
            return self::base() . Sites::prefix($site, $languageId, $here) . $suffix($path) . $query;
        }
        if (null === $target) {
            return ($request ? self::base() : self::currentOrigin()) . Sites::prefix($site, $languageId, null) . $suffix($path) . $query;
        }

        return self::origin($target) . Sites::prefix($site, $languageId, $target) . $suffix($path) . $query;
    }

    /** Is an address of this website and language served on the current domain (relative link)? */
    private static function servedHere(Site $site, int $languageId, ?Domain $here, ?Domain $target): bool
    {
        if (null === $here) {
            // unknown host or no domains: the main website (and websites without a domain) under the requested address
            return $site->isMain() || null === $target;
        }
        if ($here->site !== $site->key) {
            return false;
        }
        if (DomainRole::Variant === $here->role) {
            return $here->serves($languageId);
        }

        return null === $target || $target->id === $here->id || $target->host === $here->host;
    }

    private static function inMirror(Site $site, int $id): bool
    {
        if ($id === $site->root) {
            return true;
        }

        return !$site->single && in_array($site->root, Article::get($id)->path ?? [], true);
    }

    /**
     * Language versions of a page: all languages of its website in which the page is online (for the language switch).
     * With $all also offline ones (for editors). On an entry's address: the entry's language versions.
     *
     * @return list<array{id: int, code: string, name: string, url: string, current: bool, online: bool}>
     */
    public static function alternates(Article $article, bool $all = false): array
    {
        $entry = self::$current?->entry;
        $entry = null !== $entry && $entry->articleId === $article->id ? $entry : null;
        $out = [];
        foreach (Language::getAll() as $l) {
            $a = Article::get($article->id, $l->id);
            if (!$a || null === Routes::path($article->id, $l->id)) {
                continue;   // not a language of the page's website
            }
            $online = $l->isOnline() && $a->isOnline();
            if (!$all && !$online) {
                continue;
            }
            $url = null !== $entry ? self::urlFor($entry->source, $entry->id, $l->id) : self::url($article->id, $l->id);
            if ('' === $url && null !== $entry) {
                $url = self::url($article->id, $l->id);   // entry does not exist in this language: page
            }
            $out[] = ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'url' => $url, 'current' => $l->id === $article->languageId, 'online' => $online];
        }

        return $out;
    }

    /** Canonical, absolute address of a page (primary domain of its website and language) */
    public static function canonical(int $id, int $languageId): string
    {
        $path = Routes::path($id, $languageId);

        return null === $path ? '' : self::canonicalPath($path, Routes::isCategory($id, $languageId), $languageId, Routes::site($id, $languageId));
    }

    /** Canonical absolute address of an entry ('' = none) */
    public static function canonicalFor(string $source, string|int $id, int $languageId): string
    {
        $path = Routes::entryPath($source, (string) $id, $languageId);

        return null === $path ? '' : self::canonicalPath($path, false, $languageId, Routes::entrySite($source, (string) $id, $languageId));
    }

    private static function canonicalPath(string $path, bool $category, int $languageId, ?string $siteKey): string
    {
        $site = Sites::get($siteKey ?? Site::MAIN) ?? Sites::main();
        $target = Sites::primary($site, $languageId);
        $origin = null !== $target ? self::origin($target) : self::currentOrigin();

        return $origin . Sites::prefix($site, $languageId, $target) . ('' === $path ? '/' : '/' . self::config()->format->append($path, $category));
    }

    /** Address of the Markdown version of an address (/seite → /seite.md, / → /index.md) */
    public static function markdownUrl(string $url): string
    {
        [$u, $q] = array_pad(explode('?', $url, 2), 2, '');
        $path = (string) parse_url($u, PHP_URL_PATH);
        $prefix = substr($u, 0, strlen($u) - strlen($path));
        $md = str_ends_with($path, '/') ? $path . 'index.md' : self::config()->format->strip($path) . '.md';

        return $prefix . $md . ('' !== $q ? '?' . $q : '');
    }

    /** Base path of the website (subfolder), without trailing slash */
    public static function base(): string
    {
        if (!Core::hasRequest()) {
            return '';
        }
        $base = Core::getRequest()->getBasePath();
        if (Core::isBackend()) {
            $base = substr($base, 0, (int) strrpos($base, '/'));
        }

        return rtrim($base, '/');
    }

    /** Scheme, host and base path of a domain */
    public static function origin(Domain $d): string
    {
        if (Core::hasRequest() && Sites::host(Core::getRequest()->getHost()) === $d->host) {
            return self::currentOrigin();
        }
        // keep a non-standard port only for local development
        $port = Core::hasRequest() ? (int) Core::getRequest()->getPort() : 443;
        $portPart = Sites::isLocal($d->host) && !in_array($port, [80, 443], true) ? ':' . $port : '';

        return self::scheme($d) . '://' . $d->host . $portPart . self::base();
    }

    private static function scheme(Domain $d): string
    {
        if ($d->https) {
            return 'https';
        }

        return Core::hasRequest() ? Core::getRequest()->getScheme() : 'https';
    }

    private static function currentOrigin(): string
    {
        return Core::hasRequest() ? Core::getRequest()->getSchemeAndHttpHost() . self::base() : rtrim((string) Core::getProject()->baseUrl, '/');
    }

    public static function absolute(string $url): string
    {
        return preg_match('~^https?://~i', $url) ? $url : self::currentOrigin() . (str_starts_with($url, self::base() . '/') ? substr($url, strlen(self::base())) : $url);
    }

    /**
     * Redirect (only for GET/HEAD) – for components; relative addresses become absolute.
     *
     * @param bool $cache cache a 301 for an hour – not for addresses that may change (title of a record)
     */
    public static function redirectTo(string $url, int $code = 301, bool $cache = true): void
    {
        self::redirect(self::absolute($url), $code, $cache);
    }

    private static function redirect(string $url, int $code, bool $cache = true): void
    {
        if (!self::$canRedirect) {
            return;
        }
        header('Location: ' . (string) preg_replace_callback('~[^\x21-\x7E]+~', static fn ($m) => rawurlencode($m[0]), $url), true, $code);
        header('Cache-Control: ' . (in_array($code, [301, 308], true) && $cache ? 'public, max-age=3600' : 'no-cache'));
        if ('' !== self::config()->redirectBy) {
            header('X-Redirect-By: ' . self::config()->redirectBy);
        }
        exit;
    }

    /**
     * Send the response and exit (for endpoints and resolvers of components).
     *
     * @param list<string> $headers additional headers
     */
    public static function respond(string $body, string $type, array $headers = []): never
    {
        header('Content-Type: ' . $type);
        foreach ($headers as $h) {
            header($h);
        }
        echo $body;
        exit;
    }

    // ------------------------------------------------------------------ Own endpoints

    /** @internal Keep sitemap and robots.txt out of proxy caches (otherwise the old one stays valid long after a change) */
    #[AsRoutesEndpoint('/sitemap.xml')]
    public static function sitemap(): void
    {
        if (Sitemap::wantsHtml()) {
            self::respond(Sitemap::html(self::site(), self::$domain) ?? '', 'text/html; charset=utf-8', ['Cache-Control: no-cache', 'X-Robots-Tag: noindex', 'Vary: Accept, User-Agent']);
        }
        self::respond(Sitemap::xml(self::site(), self::$domain) ?? '', 'application/xml; charset=utf-8', ['Cache-Control: no-cache', 'Vary: Accept, User-Agent']);
    }

    /** @internal Parts from Sitemap::MAX addresses: /sitemap-1.xml … */
    #[AsRoutesEndpoint('/sitemap-*')]
    public static function sitemapPart(string $path, string $rest): void
    {
        if (preg_match('~^([1-9][0-9]*)\.xml$~', $rest, $m) && Sitemap::wantsHtml() && null !== ($html = Sitemap::html(self::site(), self::$domain, (int) $m[1]))) {
            self::respond($html, 'text/html; charset=utf-8', ['Cache-Control: no-cache', 'X-Robots-Tag: noindex']);
        }
        if (preg_match('~^([1-9][0-9]*)\.xml$~', $rest, $m) && null !== ($xml = Sitemap::xml(self::site(), self::$domain, (int) $m[1]))) {
            self::respond($xml, 'application/xml; charset=utf-8', ['Cache-Control: no-cache']);
        }
    }

    /** @internal */
    #[AsRoutesEndpoint('/sitemap.xsl')]
    public static function sitemapXsl(): void
    {
        self::respond(Sitemap::xsl(), 'text/xsl; charset=utf-8');
    }

    /** @internal */
    #[AsRoutesEndpoint('/robots.txt')]
    public static function robots(): void
    {
        self::respond(Robots::text(self::site(), self::$domain), 'text/plain; charset=utf-8', ['Cache-Control: no-cache']);
    }

    /** @internal */
    #[AsRoutesEndpoint('/llms.txt')]
    public static function llms(): void
    {
        if (null !== ($txt = Llms::text(self::site(), self::$domain))) {
            self::respond($txt, 'text/plain; charset=utf-8', ['Cache-Control: no-cache', 'X-Robots-Tag: noindex']);
        }
    }

    /** @internal */
    #[AsRoutesEndpoint('/llms-full.txt')]
    public static function llmsFull(): void
    {
        if (null !== ($txt = Llms::text(self::site(), self::$domain, true))) {
            self::respond($txt, 'text/plain; charset=utf-8', ['Cache-Control: no-cache', 'X-Robots-Tag: noindex']);
        }
    }
}
