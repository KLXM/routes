<?php

namespace Klxm\Routes;

use InvalidArgumentException;
use Klxm\Routes\Attribute\AsRedirects;
use Klxm\Routes\ExtensionPoint\RedirectMatched;
use Normalizer;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Language\Language;
use Throwable;

use function array_fill;
use function array_key_exists;
use function array_pad;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function mb_check_encoding;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function rtrim;
use function sha1;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const PHP_URL_PATH;

/**
 * Redirects (table rex_routes_redirect, classes with {@see AsRedirects}) and 404 log (rex_routes_404):
 *
 *  - Source: path without domain, optionally with ?query, optionally with * at the end (prefix); for one website or all.
 *    Target: link scheme (redaxo://ID, route://…, media://…), /path or https://…; „*“ in the target takes over the rest.
 *    Code 301, 302, 303, 307, 308 or 410 (gone).
 *  - Applies only if no page matches. Compared without trailing slash, ignoring ASCII case and percent-encoding.
 *  - Exact source before wildcard, longest prefix wins, the website's rules before those for all. The request's query
 *    is kept (unless switched off). Chains are resolved when saving, loops rejected.
 *  - redaxo://ID follows renamed and moved pages automatically; changed paths create „alter Pfad → redaxo://ID“.
 *  - 404 log: the last MAX_404 distinct paths with count – no IP, no referrer.
 *
 * @internal
 */
final class Redirects
{
    public const string TABLE = 'rex_routes_redirect';
    public const string TABLE_404 = 'rex_routes_404';
    public const array CODES = [301, 302, 303, 307, 308, 410];
    public const int MAX_404 = 200;
    /** Requests that never go into the 404 log (attack scans, files) */
    private const string NO_LOG = '~^/(wp-|wordpress|xmlrpc|\\.|cgi-bin|phpmyadmin|pma|vendor/|assets/|media/|node_modules|composer\\.|package(-lock)?\\.json|_?config|configuration|secrets?|backup|apple-touch-icon|browserconfig\\.xml|favicon|ncss/)|\\.(map|php\\d?|phtml|asp|aspx|jsp|cgi|sql|bak|old|orig|swp|zip|gz|tar|rar|7z|ini|log|env|ya?ml|rb|ru|conf|cfg|lock|py|sh|pl|codekit\\d?|key|pem|crt|css|js)$~i';

    /** @var list<array<string, mixed>>|null rules of the classes with #[AsRedirects] */
    private static ?array $code = null;

    public static function normalize(string $in): string
    {
        $s = trim($in);
        if ('' === $s) {
            return '';
        }
        if (preg_match('~^(https?:)?//~i', $s)) {
            $p = parse_url(str_starts_with($s, '//') ? 'http:' . $s : $s);
            if (!$p) {
                return '';
            }
            $s = ($p['path'] ?? '/') . (isset($p['query']) && '' !== $p['query'] ? '?' . $p['query'] : '');
        }
        $s = explode('#', $s, 2)[0];
        [$path, $query] = array_pad(explode('?', $s, 2), 2, null);
        $dec = rawurldecode((string) $path);
        $path = mb_check_encoding($dec, 'UTF-8') ? $dec : (string) $path;
        $path = (string) preg_replace('~[\x00-\x1F\x7F]~', '', $path);
        $path = '/' . ltrim((string) preg_replace('~/{2,}~', '/', $path), '/');
        if (class_exists(Normalizer::class)) {
            $path = Normalizer::normalize($path, Normalizer::FORM_C) ?: $path;
        }
        $query = null !== $query ? trim($query) : '';

        return $path . ('' !== $query ? '?' . $query : '');
    }

    /** Comparison key: without trailing slash (except „/“), ASCII lowercase */
    public static function key(string $normalized): string
    {
        [$path, $query] = array_pad(explode('?', $normalized, 2), 2, '');
        if ('/' !== $path) {
            $path = rtrim($path, '/');
        }

        return strtolower('' === $path ? '/' : $path) . ('' !== $query ? '?' . strtolower($query) : '');
    }

    public static function isWildcard(string $source): bool
    {
        return !str_contains($source, '?') && str_ends_with($source, '*');
    }

    /**
     * Matching rule: [rule, rest] or null (pure function). Exact before wildcard, longest prefix wins.
     *
     * @param list<array<string, mixed>> $rules
     */
    public static function pick(array $rules, string $path, string $query = ''): ?array
    {
        $trail = '/' !== $path && str_ends_with($path, '/');
        $base = '/' === $path ? '/' : rtrim($path, '/');
        $keys = '' !== $query ? [self::key($base . '?' . $query), self::key($base)] : [self::key($base)];
        foreach ($keys as $k) {
            foreach ($rules as $r) {
                if ((int) ($r['active'] ?? 1) && !(int) ($r['wildcard'] ?? 0) && self::key(self::normalize((string) $r['source'])) === $k) {
                    return [$r, ''];
                }
            }
        }
        $best = null;
        $bestLen = -1;
        $hay = strtolower($base) . '/';
        foreach ($rules as $r) {
            if (!(int) ($r['active'] ?? 1) || !(int) ($r['wildcard'] ?? 0)) {
                continue;
            }
            $prefix = strtolower(substr(self::normalize((string) $r['source']), 0, -1));
            if ('' === $prefix || !str_starts_with($hay, $prefix) || strlen($prefix) <= $bestLen) {
                continue;
            }
            $best = $r;
            $bestLen = strlen($prefix);
        }
        if (null === $best) {
            return null;
        }
        $rest = rtrim(substr($base . '/', $bestLen), '/');
        if ('' !== $rest && $trail) {
            $rest .= '/';
        }

        return [$best, $rest];
    }

    /**
     * Rule for a requested address of a website.
     *
     * @return array{rule: array<string, mixed>, code: int, location: string}|null
     */
    public static function match(string $path, string $query = '', string $site = Site::MAIN): ?array
    {
        $path = self::normalize($path);
        if ('' === $path) {
            return null;
        }
        $base = explode('?', $path, 2)[0];
        $trimmed = '/' === $base ? '/' : rtrim($base, '/');
        $hashes = [sha1(self::key($trimmed))];
        if ('' !== $query) {
            array_unshift($hashes, sha1(self::key($trimmed . '?' . $query)));
        }
        try {
            $rules = Sql::factory()->getArray('SELECT * FROM ' . self::TABLE . ' WHERE active = 1 AND (expires IS NULL OR expires > NOW()) AND site IN (?, \'\')
                AND (source_hash IN (' . implode(',', array_fill(0, count($hashes), '?')) . ') OR wildcard = 1) ORDER BY site DESC, id', [$site, ...$hashes]);
        } catch (Throwable) {
            $rules = [];
        }
        foreach (self::codeRules() as $r) {
            if (in_array($r['site'], [$site, ''], true) && ((int) $r['wildcard'] || in_array($r['source_hash'], $hashes, true))) {
                $rules[] = $r;
            }
        }
        $picked = self::pick($rules, $base, $query);
        if (!$picked) {
            return null;
        }
        [$rule, $rest] = $picked;
        $code = in_array((int) $rule['code'], self::CODES, true) ? (int) $rule['code'] : 301;
        if (410 === $code) {
            return ['rule' => $rule, 'code' => 410, 'location' => ''];
        }
        $siteObj = Sites::get($site) ?? Sites::main();
        $loc = self::targetUrl((string) $rule['target'], $rest, Sites::splitLanguage($base, $siteObj, Router::domain())[0]);
        if (null === $loc) {
            return null;
        }
        if ((int) ($rule['keep_query'] ?? 1) && !str_contains((string) $rule['source'], '?') && '' !== $query) {
            [$u, $frag] = array_pad(explode('#', $loc, 2), 2, null);
            $loc = $u . (str_contains($u, '?') ? '&' : '?') . $query . (null !== $frag ? '#' . $frag : '');
        }
        $loc = Extension::dispatch(new RedirectMatched($loc, $rule, $code));
        if (!is_string($loc) || '' === $loc) {
            return null;
        }
        // Loop (target = source): no redirect
        $locPath = preg_match('~^https?://~i', $loc) ? (string) parse_url($loc, PHP_URL_PATH) : explode('?', explode('#', $loc, 2)[0], 2)[0];
        if (self::key(self::normalize($locPath)) === self::key($trimmed)) {
            return null;
        }

        return ['rule' => $rule, 'code' => $code, 'location' => $loc];
    }

    /**
     * Split internal targets: `redaxo://ID[@language][#anchor]` (page) and `route://source/ID[@language]` (entry of a source).
     * Without a language, the language of the requested URL applies (rules of older versions stored none).
     *
     * @return array{type: 'page'|'entry', id: string, source: string, lang: ?int, anchor: string}|null
     */
    public static function parseTarget(string $target): ?array
    {
        $t = trim($target);
        if (preg_match('~^redaxo://(\d+)(?:@(\d+))?(#[\w-]+)?$~', $t, $m)) {
            return ['type' => 'page', 'id' => $m[1], 'source' => '', 'lang' => '' !== ($m[2] ?? '') ? (int) $m[2] : null, 'anchor' => $m[3] ?? ''];
        }
        if (preg_match('~^route://([^/]+)/([^@]+)(?:@(\d+))?$~', $t, $m)) {
            return ['type' => 'entry', 'id' => $m[2], 'source' => $m[1], 'lang' => '' !== ($m[3] ?? '') ? (int) $m[3] : null, 'anchor' => ''];
        }

        return null;
    }

    /**
     * Target URL or null (page missing or offline, file deleted …).
     *
     * @param int|null $languageId language of the requested URL – for internal targets without their own language
     */
    public static function targetUrl(string $target, string $rest = '', ?int $languageId = null): ?string
    {
        $url = LinkSchemes::url($target, $languageId ?? Language::getStartId(), $rest);

        return null !== $url && '' !== $url ? $url : null;
    }

    /**
     * Test an address: which rule would apply and where it leads (for the interface „Adresse testen“).
     *
     * @return array{rule: array<string, mixed>, code: int, location: string}|null
     */
    public static function explain(string $address, string $site = Site::MAIN): ?array
    {
        $n = self::normalize($address);
        [$path, $query] = array_pad(explode('?', $n, 2), 2, '');

        return '' !== $path ? self::match($path, $query, $site) : null;
    }

    /** Is there a rule for exactly this address (no wildcard)? */
    public static function exists(string $source, string $site = Site::MAIN): bool
    {
        $hash = sha1(self::key(self::normalize($source)));
        foreach (self::codeRules() as $r) {
            if (!(int) $r['wildcard'] && $r['source_hash'] === $hash && in_array($r['site'], [$site, ''], true)) {
                return true;
            }
        }

        return [] !== Sql::factory()->getArray('SELECT id FROM ' . self::TABLE . ' WHERE source_hash = ? AND wildcard = 0 AND site IN (?, \'\') LIMIT 1', [$hash, $site]);
    }

    public static function hit(int $id): void
    {
        if ($id < 1) {
            return;   // rule from code
        }
        try {
            Sql::factory()->setQuery('UPDATE ' . self::TABLE . ' SET hits = hits + 1, last_hit = NOW() WHERE id = ?', [$id]);
        } catch (Throwable) {
            // Counting is never more important than the redirect itself
        }
    }

    /**
     * Changed paths (Routes::rebuild): remove the new URL from exact rules (a real page takes precedence), old URL of
     * online pages or entries → target (redaxo://ID@lang, route://source/ID@lang; an existing rule with the same source
     * takes over the target – no chains). Also when a page moved to another website.
     *
     * @param list<array{target: string, lang: int, old: string, new: string, site?: string, oldSite?: string, online: bool}> $changes
     */
    public static function pathsChanged(array $changes): void
    {
        $sql = Sql::factory();
        foreach ($changes as $c) {
            $site = Sites::get($c['site'] ?? Site::MAIN) ?? Sites::main();
            $oldSite = Sites::get($c['oldSite'] ?? $site->key) ?? $site;
            $new = self::normalize(Sites::prefix($site, $c['lang'], Sites::primary($site, $c['lang'])) . '/' . $c['new']);
            $sql->setQuery('DELETE FROM ' . self::TABLE . ' WHERE source_hash = ? AND wildcard = 0 AND site = ? AND origin = ?', [sha1(self::key($new)), $site->key, 'auto']);
            if (!$c['online'] || ('' === $c['old'] && $oldSite->key === $site->key) || ($c['old'] === $c['new'] && $oldSite->key === $site->key)) {
                continue;
            }
            $old = self::normalize(Sites::prefix($oldSite, $c['lang'], Sites::primary($oldSite, $c['lang'])) . '/' . $c['old']);
            $target = $c['target'] . '@' . $c['lang'];   // with language, otherwise /en/old would lead to the page in the default language
            $row = $sql->getArray('SELECT id FROM ' . self::TABLE . ' WHERE source_hash = ? AND wildcard = 0 AND site = ? LIMIT 1', [sha1(self::key($old)), $oldSite->key])[0] ?? null;
            if ($row) {
                $sql->setQuery('UPDATE ' . self::TABLE . ' SET target = ?, code = 301, active = 1, updated = NOW() WHERE id = ?', [$target, $row['id']]);
                continue;
            }
            self::save(['source' => $old, 'target' => $target, 'code' => 301, 'site' => $oldSite->key,
                'note' => mb_substr('Automatisch: Adresse geändert zu ' . $new, 0, 190), 'origin' => 'auto']);
        }
    }

    /**
     * Create or update a rule (id > 0); returns the ID. A target that is itself the source of a rule takes over its
     * target (no chains); a rule leading to itself is rejected.
     *
     * @param array<string, mixed> $r source, target, code, site, keep_query, note, origin, active, expires (Y-m-d or null)
     * @throws InvalidArgumentException
     */
    public static function save(array $r, int $id = 0): int
    {
        $source = self::normalize((string) $r['source']);
        if ('' === $source || '/' === $source && '' === (string) ($r['site'] ?? '')) {
            throw new InvalidArgumentException('Bitte eine Quelle wie „/alte-seite“ angeben.');
        }
        $code = in_array((int) ($r['code'] ?? 301), self::CODES, true) ? (int) $r['code'] : 301;
        $site = (string) ($r['site'] ?? '');
        $target = 410 === $code ? '' : trim((string) $r['target']);
        if (410 !== $code && !LinkSchemes::valid($target)) {
            throw new InvalidArgumentException('Ungültiges Ziel „' . $target . '“: eine Seite, ein Pfad wie „/kontakt“ oder eine Adresse mit https://.');
        }
        if (str_starts_with($target, '/') && !str_contains($target, '*')) {
            $hop = Sql::factory()->getArray('SELECT target, code FROM ' . self::TABLE . ' WHERE source_hash = ? AND wildcard = 0 AND active = 1 AND site IN (?, \'\') AND id <> ? LIMIT 1',
                [sha1(self::key(self::normalize($target))), '' !== $site ? $site : Site::MAIN, $id])[0] ?? null;
            if (null !== $hop && 410 !== (int) $hop['code']) {
                $target = (string) $hop['target'];   // one hop instead of a chain
            }
        }
        if ('' !== $target && str_starts_with($target, '/') && self::key(self::normalize($target)) === self::key($source)) {
            throw new InvalidArgumentException('Die Weiterleitung würde auf sich selbst zeigen.');
        }
        $wild = self::isWildcard($source);
        $values = [
            'source' => $source, 'source_hash' => sha1(self::key($source)), 'wildcard' => $wild ? 1 : 0, 'site' => $site,
            'target' => $target, 'code' => $code, 'keep_query' => (int) ($r['keep_query'] ?? 1),
            'note' => mb_substr(trim((string) ($r['note'] ?? '')), 0, 190), 'origin' => (string) ($r['origin'] ?? 'manual'), 'active' => (int) ($r['active'] ?? 1),
        ];
        $sql = Sql::factory()->setTable(self::TABLE)->setValues($values);
        if (array_key_exists('expires', $r)) {
            $sql->setValue('expires', null !== $r['expires'] && '' !== $r['expires'] ? date('Y-m-d 23:59:59', (int) strtotime((string) $r['expires'])) : null);
        }
        if ($id > 0) {
            $sql->setWhere(['id' => $id])->setRawValue('updated', 'NOW()')->update();

            return $id;
        }
        $sql->setRawValue('created', 'NOW()')->setRawValue('updated', 'NOW()')->insert();

        return (int) $sql->getLastId();
    }

    /** Export of the rules (CSV, semicolon, UTF-8 with BOM): source;target;code;site;note;active;expires */
    public static function export(): string
    {
        $out = "\u{FEFF}source;target;code;site;note;active;expires\n";
        foreach (Sql::factory()->getArray('SELECT * FROM ' . self::TABLE . ' WHERE origin <> ? ORDER BY site, source', ['auto']) as $r) {
            $out .= implode(';', array_map(static fn ($v): string => '"' . str_replace('"', '""', (string) $v) . '"',
                [$r['source'], $r['target'], $r['code'], $r['site'], $r['note'], $r['active'], null !== $r['expires'] ? substr((string) $r['expires'], 0, 10) : ''])) . "\n";
        }

        return $out;
    }

    /**
     * Import rules from CSV (as exported; also with comma). Existing sources of the same website are updated.
     *
     * @return array{saved: int, errors: list<string>}
     */
    public static function import(string $csv): array
    {
        $csv = (string) preg_replace('~^\x{FEFF}~u', '', $csv);
        $lines = preg_split('~\R~', trim($csv)) ?: [];
        $sep = str_contains($lines[0] ?? '', ';') ? ';' : ',';
        $saved = 0;
        $errors = [];
        foreach ($lines as $i => $line) {
            $cols = str_getcsv($line, $sep, '"', '');
            if (0 === $i && 'source' === strtolower(trim((string) ($cols[0] ?? '')))) {
                continue;
            }
            [$source, $target, $code, $site, $note, $active, $expires] = array_pad(array_map('trim', array_map('strval', $cols)), 7, '');
            if ('' === $source) {
                continue;
            }
            try {
                $existing = Sql::factory()->getArray('SELECT id FROM ' . self::TABLE . ' WHERE source_hash = ? AND site = ? LIMIT 1', [sha1(self::key(self::normalize($source))), $site])[0]['id'] ?? 0;
                self::save(['source' => $source, 'target' => $target, 'code' => '' !== $code ? (int) $code : 301, 'site' => $site, 'note' => $note,
                    'active' => '' === $active ? 1 : (int) $active, 'expires' => '' !== $expires ? $expires : null, 'origin' => 'import'], (int) $existing);
                ++$saved;
            } catch (Throwable $e) {
                $errors[] = 'Zeile ' . ($i + 1) . ': ' . $e->getMessage();
            }
        }

        return ['saved' => $saved, 'errors' => $errors];
    }

    /**
     * Rules from classes with #[AsRedirects] – read-only, after those of the database.
     *
     * @return list<array<string, mixed>>
     */
    public static function codeRules(): array
    {
        if (null !== self::$code) {
            return self::$code;
        }
        self::$code = [];
        try {
            $found = ClassDiscovery::getInstance()->discoverByAttribute(AsRedirects::class, RedirectDefinition::class);
        } catch (Throwable) {
            return [];
        }
        foreach ($found as $class => $attr) {
            try {
                foreach (new $class()->rules() as $rule) {
                    $source = self::normalize((string) ($rule['source'] ?? ''));
                    $code = in_array((int) ($rule['code'] ?? 301), self::CODES, true) ? (int) $rule['code'] : 301;
                    if ('' === $source || (410 !== $code && !LinkSchemes::valid((string) ($rule['target'] ?? '')))) {
                        continue;
                    }
                    self::$code[] = ['id' => 0, 'source' => $source, 'source_hash' => sha1(self::key($source)), 'wildcard' => self::isWildcard($source) ? 1 : 0,
                        'target' => (string) ($rule['target'] ?? ''), 'code' => $code, 'site' => (string) ($rule['site'] ?? $attr->site),
                        'keep_query' => (int) ($rule['keepQuery'] ?? 1), 'active' => 1, 'origin' => 'code', 'note' => $attr->key];
                }
            } catch (Throwable) {
                // a broken class must not take the website down
            }
        }

        return self::$code;
    }

    /** Remember a 404 (without IP); limited to MAX_404 distinct paths */
    public static function log404(string $path, string $site = Site::MAIN): void
    {
        if (preg_match(self::NO_LOG, $path)) {
            return;
        }
        try {
            $sql = Sql::factory();
            $hash = sha1($site . '|' . self::key($path));
            $sql->setQuery('UPDATE ' . self::TABLE_404 . ' SET hits = hits + 1, last_seen = NOW() WHERE path_hash = ?', [$hash]);
            if (0 === $sql->getRows()) {
                $sql->setQuery('INSERT INTO ' . self::TABLE_404 . ' (site, path, path_hash, hits, first_seen, last_seen) VALUES (?, ?, ?, 1, NOW(), NOW())', [$site, mb_substr($path, 0, 500), $hash]);
                $sql->setQuery('DELETE FROM ' . self::TABLE_404 . ' WHERE id NOT IN (SELECT id FROM (SELECT id FROM ' . self::TABLE_404 . ' ORDER BY last_seen DESC LIMIT ' . self::MAX_404 . ') k)');
            }
        } catch (Throwable) {
            // The log is never more important than the page
        }
    }
}
