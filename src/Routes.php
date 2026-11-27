<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\PageAddressChanged;
use Klxm\Routes\ExtensionPoint\RoutesRebuilt;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Language\Language;
use Throwable;

use function array_fill;
use function array_filter;
use function array_keys;
use function array_map;
use function count;
use function explode;
use function function_exists;
use function implode;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;
use function mb_strtolower;
use function preg_replace;
use function var_export;

use const JSON_UNESCAPED_UNICODE;

/**
 * Stored addresses (model from KLXM Studio – Core\Pages):
 *
 *  - Pages (rex_routes_path): one fixed slug per language. It is created from the name and stays the same on renaming
 *    (stable addresses); it can be changed via setSlug(). path = slugs of the parent categories + own slug,
 *    relative to the website the page belongs to ({@see Sites::owner()}): its start point (and the start page) = ''.
 *  - Entries of the sources (rex_routes_entry): path of the page + slug of the entry ({@see RouteSource}), website of the page.
 *  - Paths are recalculated after structure changes (rebuild); changed paths (or websites) automatically get a 301 redirect.
 *    Stored without language prefix (/en/…) and without suffix ({@see UrlFormat}).
 *  - Cache: addresses of the pages as a PHP file (OPcache) – one file for all pages, one per source (loaded only on
 *    demand). An address that is not a page costs one indexed query.
 */
final class Routes
{
    public const string TABLE = 'rex_routes_path';
    public const string ENTRY_TABLE = 'rex_routes_entry';

    /** @var array<int, array<int, array{0: string, 1: string, 2: bool, 3: string, 4: int|null}>>|null page => language => [slug, path, menu item, website, forward] */
    private static ?array $pages = null;

    private static bool $volatile = false;

    /** @var array<string, array<int, array<string, int>>>|null website => language => path => page */
    private static ?array $byPath = null;

    /** @var array<string, array<string, array<int, array{0: string, 1: int, 2: string}>>> source => ID => language => [path, page, website] */
    private static array $entries = [];

    // ------------------------------------------------------------------ Slugs

    /** Slug of a name in a language ({@see SlugRules}, RoutingConfig::$slugs) */
    public static function slugify(string $s, ?int $languageId = null): string
    {
        return Router::config()->slugs->slugify($s, $languageId);
    }

    /** Slug with „/“ (entries): each part cleaned, empty ones are dropped */
    public static function slugifyPath(string $s, ?int $languageId = null): string
    {
        $parts = array_filter(array_map('trim', explode('/', $s)), static fn (string $p) => '' !== $p);

        return implode('/', array_map(static fn (string $p): string => self::slugify($p, $languageId), $parts)) ?: 'seite';
    }

    // ------------------------------------------------------------------ Pages

    /** Path ('' = start page) of a page in a language – or null */
    public static function path(int $articleId, int $languageId): ?string
    {
        return self::pages()[$articleId][$languageId][1] ?? null;
    }

    public static function slug(int $articleId, int $languageId): ?string
    {
        return self::pages()[$articleId][$languageId][0] ?? null;
    }

    /** Page that links to a category lead to instead („Kategorien überspringen“) – or null */
    public static function forward(int $articleId, int $languageId): ?int
    {
        return self::pages()[$articleId][$languageId][4] ?? null;
    }

    /** Menu item (start article of a category)? – for the suffix in the mixed format */
    public static function isCategory(int $articleId, int $languageId): bool
    {
        return self::pages()[$articleId][$languageId][2] ?? false;
    }

    /** Website of a page (key) – null without address */
    public static function site(int $articleId, int $languageId): ?string
    {
        return self::pages()[$articleId][$languageId][3] ?? null;
    }

    /** Page for a path of a website (without language prefix, without suffix, without outer slashes) */
    public static function find(string $path, int $languageId, string $site = Site::MAIN): ?int
    {
        return self::byPath()[$site][$languageId][$path] ?? null;
    }

    /** Like find(), but case-insensitive (for the redirect to the canonical spelling) */
    public static function findInsensitive(string $path, int $languageId, string $site = Site::MAIN): ?int
    {
        $want = mb_strtolower($path);
        foreach (self::byPath()[$site][$languageId] ?? [] as $p => $id) {
            if (mb_strtolower((string) $p) === $want) {
                return $id;
            }
        }

        return null;
    }

    /**
     * All pages with an address: page => language => ['slug' => …, 'path' => …, 'site' => …].
     *
     * @return array<int, array<int, array{slug: string, path: string, site: string}>>
     */
    public static function all(): array
    {
        return array_map(static fn (array $byLang) => array_map(static fn (array $r) => ['slug' => $r[0], 'path' => $r[1], 'site' => $r[3]], $byLang), self::pages());
    }

    /** Set a custom slug (page settings); empty = from the name. Returns the slug actually assigned. */
    public static function setSlug(int $articleId, int $languageId, string $slug): string
    {
        return self::setAddress($articleId, $languageId, $slug, self::options($articleId, $languageId)->ownPath);
    }

    /**
     * Sets the address of a page in one language: a slug below the parent page, or with $ownPath a complete address
     * of its own (may contain "/", e.g. "angebot/sommer"). Returns the slug actually given (numbered if taken).
     */
    public static function setAddress(int $articleId, int $languageId, string $slug, bool $ownPath): string
    {
        $slug = $ownPath ? self::slugifyPath($slug, $languageId) : self::slugify($slug, $languageId);
        Sql::factory()->setQuery('INSERT INTO ' . self::TABLE . ' (article_id, language_id, slug, path, own_path) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE slug = VALUES(slug), own_path = VALUES(own_path)', [$articleId, $languageId, $slug, '', $ownPath ? 1 : 0]);
        self::invalidate();
        self::rebuild();
        Extension::dispatch(new PageAddressChanged($articleId, $languageId, self::options($articleId, $languageId)));

        return self::slug($articleId, $languageId) ?? $slug;
    }

    /** Leaves the page out of the addresses of its subpages (all languages): /leistungen/beratung becomes /beratung */
    public static function setHidden(int $articleId, bool $hide): void
    {
        Sql::factory()->setQuery('UPDATE ' . self::TABLE . ' SET hide = ? WHERE article_id = ?', [$hide ? 1 : 0, $articleId]);
        self::invalidate();
        self::rebuild();
        Extension::dispatch(new PageAddressChanged($articleId, null, new AddressOptions(hidden: $hide)));
    }

    public static function options(int $articleId, int $languageId): AddressOptions
    {
        $r = Sql::factory()->getArray('SELECT own_path, hide FROM ' . self::TABLE . ' WHERE article_id = ? AND language_id = ?', [$articleId, $languageId])[0] ?? [];

        return new AddressOptions(ownPath: 1 === (int) ($r['own_path'] ?? 0), hidden: 1 === (int) ($r['hide'] ?? 0));
    }

    /**
     * Recalculate the paths of all pages (after structure changes), then the sources if a path has changed.
     * Missing slugs are created from the name, equal slugs on one level are numbered (-2, -3 …).
     * Deleted pages are dropped.
     */
    public static function rebuild(bool $sources = false): void
    {
        $sql = Sql::factory();
        $rows = $sql->getArray('SELECT a.id, a.parent_id, a.path, a.priority, c.id AS category, c.priority AS cat_priority, t.language_id, t.name, t.status,
                r.slug, r.path AS route, r.site AS route_site, r.own_path, r.hide, r.forward_id
            FROM rex_article a JOIN rex_article_translation t ON t.article_id = a.id
            LEFT JOIN rex_category c ON c.id = a.id
            LEFT JOIN ' . self::TABLE . ' r ON r.article_id = a.id AND r.language_id = t.language_id
            ORDER BY a.priority, a.id');
        // pages with content (for „Kategorien überspringen“)
        $filled = [];
        if (array_filter(Sites::all(), static fn (Site $s): bool => $s->settings->skipCategories > 0)) {
            foreach ($sql->getArray('SELECT DISTINCT article_id, language_id FROM rex_article_slice WHERE revision = ? AND status = 1', [ArticleRevision::LIVE]) as $f) {
                $filled[$f['article_id'] . '|' . $f['language_id']] = true;
            }
        }
        $home = Article::getSiteStartArticleId();
        $byLang = [];
        foreach ($rows as $r) {
            $byLang[(int) $r['language_id']][(int) $r['id']] = $r;
        }
        $changes = [];
        $keep = [];
        $sitesByLang = [];
        foreach ($byLang as $lang => $items) {
            // Parents first, so every page builds on the final address of its parent
            $depth = static fn (array $r): int => count(array_filter(explode('|', (string) $r['path'])));
            uasort($items, static fn (array $a, array $b): int => $depth($a) <=> $depth($b));
            $segments = [];   // page => segments of its address within its website (a website's start point: none)
            $outer = [];      // start point of a website => segments within the parent website (for its pages there)
            $siteOf = [];     // page => website
            $taken = [];      // website|address => page (unique per website and language)
            foreach ($items as $id => $r) {
                $ancestors = array_values(array_filter(array_map('intval', explode('|', (string) $r['path']))));
                $site = Sites::owner($id, $ancestors);
                if (!$site->hasLanguage($lang)) {
                    continue;   // the website doesn't offer this language: no address
                }
                $siteOf[$id] = $site->key;
                $isRoot = $id === $home || (!$site->isMain() && $site->root === $id);
                $own = 1 === (int) ($r['own_path'] ?? 0);
                $stored = (string) $r['slug'];
                $base = '' !== $stored ? ($own ? self::slugifyPath($stored, $lang) : self::slugify($stored, $lang)) : self::slugify((string) $r['name'], $lang);
                $prefix = [];
                if (!$own && !$site->settings->flat) {
                    // the next ancestor that is not hidden ("in den Adressen der Unterseiten ausblenden") gives the prefix –
                    // within the website (a website's start point gives none to its own pages)
                    foreach (array_reverse($ancestors) as $a) {
                        if (!isset($items[$a]) || 1 !== (int) ($items[$a]['hide'] ?? 0)) {
                            $prefix = ($siteOf[$a] ?? null) === $site->key ? $segments[$a] ?? [] : $outer[$a] ?? $segments[$a] ?? [(string) $a];
                            break;
                        }
                    }
                }
                $slug = $base;
                for ($n = 2; !$isRoot && isset($taken[$site->key . '|' . implode('/', [...$prefix, $slug])]); ++$n) {
                    $slug = $base . '-' . $n;
                }
                $segments[$id] = $isRoot ? [] : [...$prefix, ...explode('/', $slug)];
                if ($isRoot && $id !== $home) {
                    $outer[$id] = [...$prefix, ...explode('/', $slug)];
                }
                $path = implode('/', $segments[$id]);
                $taken[$site->key . '|' . $path] = $id;
                $keep[$id . '|' . $lang] = true;
                $oldSite = (string) ($r['route_site'] ?? '');
                $moved = null !== $r['route'] && ($path !== (string) $r['route'] || $oldSite !== $site->key);
                if (null === $r['route'] || $moved || $slug !== $stored) {
                    $sql->setQuery('INSERT INTO ' . self::TABLE . ' (article_id, language_id, site, slug, path) VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE site = VALUES(site), slug = VALUES(slug), path = VALUES(path)', [$id, $lang, $site->key, $slug, $path]);
                    if (null === $r['route'] || $moved) {
                        $sources = true;   // Entries below this page get a new path
                    }
                    if ($moved) {
                        $changes[] = ['target' => 'redaxo://' . $id, 'lang' => $lang, 'old' => (string) $r['route'], 'new' => $path,
                            'site' => $site->key, 'oldSite' => '' !== $oldSite ? $oldSite : $site->key, 'online' => 1 === (int) $r['status']];
                    }
                }
            }
            $sitesByLang[$lang] = $siteOf;
        }
        // „Kategorien überspringen“: links to a category lead to its first online subpage
        foreach ($byLang as $lang => $items) {
            $children = [];
            foreach ($items as $id => $r) {
                if ($id !== (int) $r['parent_id'] && (int) $r['parent_id'] > 0 && 1 === (int) $r['status']) {
                    $children[(int) $r['parent_id']][] = [null !== $r['category'] ? 0 : 1, (int) ($r['category'] ? $r['cat_priority'] : $r['priority']), $id];
                }
            }
            foreach ($items as $id => $r) {
                $site = Sites::get($sitesByLang[$lang][$id] ?? Site::MAIN) ?? Sites::main();
                $mode = $site->settings->skipCategories;
                $forward = null;
                if ($mode > 0 && null !== $r['category'] && $id !== $home && $id !== $site->root && !empty($children[$id])
                    && (2 === $mode || !isset($filled[$id . '|' . $lang]))) {
                    sort($children[$id]);
                    $forward = $children[$id][0][2];
                }
                if ($forward !== (null !== $r['forward_id'] ? (int) $r['forward_id'] : null) && isset($keep[$id . '|' . $lang])) {
                    $sql->setQuery('UPDATE ' . self::TABLE . ' SET forward_id = ? WHERE article_id = ? AND language_id = ?', [$forward, $id, $lang]);
                }
            }
        }

        // Remove deleted pages/languages
        foreach ($sql->getArray('SELECT article_id, language_id FROM ' . self::TABLE) as $e) {
            if (!isset($keep[$e['article_id'] . '|' . $e['language_id']])) {
                $sql->setQuery('DELETE FROM ' . self::TABLE . ' WHERE article_id = ? AND language_id = ?', [$e['article_id'], $e['language_id']]);
                $sources = true;
            }
        }
        self::invalidate();
        Redirects::pathsChanged($changes);
        if ($sources) {
            foreach (Sources::all() as $key => $_) {
                self::rebuildSource($key, false);
            }
            // Entries of sources that no longer exist (AddOn removed)
            $known = array_keys(Sources::all());
            $sql->setQuery('DELETE FROM ' . self::ENTRY_TABLE . ($known ? ' WHERE source NOT IN (' . implode(',', array_fill(0, count($known), '?')) . ')' : ''), $known);
        }
        Extension::dispatch(new RoutesRebuilt());
    }

    // ------------------------------------------------------------------ Entries of the sources

    /** Path of an entry (without language prefix and suffix) – or null */
    public static function entryPath(string $source, string $id, int $languageId): ?string
    {
        return self::entriesOf($source)[$id][$languageId][0] ?? null;
    }

    /** Page that shows an entry – or null */
    public static function entryArticle(string $source, string $id, int $languageId): ?int
    {
        return self::entriesOf($source)[$id][$languageId][1] ?? null;
    }

    /** Website of an entry (its page's) – or null */
    public static function entrySite(string $source, string $id, int $languageId): ?string
    {
        return self::entriesOf($source)[$id][$languageId][2] ?? null;
    }

    /** @return list<int> languages in which an entry exists */
    public static function entryLanguages(string $source, string $id): array
    {
        return array_keys(self::entriesOf($source)[$id] ?? []);
    }

    /** Entry for a path (without language prefix, without suffix) – case-insensitive, the router then redirects */
    public static function findEntry(string $path, int $languageId, string $site = Site::MAIN): ?RouteEntry
    {
        try {
            $r = Sql::factory()->getArray('SELECT * FROM ' . self::ENTRY_TABLE . ' WHERE site = ? AND language_id = ? AND path = ? LIMIT 1', [$site, $languageId, $path])[0] ?? null;
        } catch (Throwable) {
            return null;
        }

        return null !== $r ? self::entryOf($r) : null;
    }

    /**
     * Additional path of an entry („/aktuelles/sommerfest/ical“): the source declares it ({@see RouteSource::subPaths()}),
     * the page gets the entry's parameters plus those of the additional path.
     */
    public static function findSubPath(string $path, int $languageId, string $site = Site::MAIN): ?RouteMatch
    {
        $pos = strrpos($path, '/');
        if (false === $pos) {
            return null;
        }
        $sub = strtolower(substr($path, $pos + 1));
        $entry = self::findEntry(substr($path, 0, $pos), $languageId, $site);
        $params = null !== $entry ? (Sources::get($entry->source)?->subPaths()[$sub] ?? null) : null;

        return null !== $entry && null !== $params ? Router::entryMatch($entry, $params, $sub) : null;
    }

    /**
     * Stored entries (sitemap): all or those of one source.
     *
     * @return iterable<RouteEntry>
     */
    public static function entries(?string $source = null): iterable
    {
        try {
            $rows = null === $source
                ? Sql::factory()->getArray('SELECT * FROM ' . self::ENTRY_TABLE . ' ORDER BY source, entity, language_id')
                : Sql::factory()->getArray('SELECT * FROM ' . self::ENTRY_TABLE . ' WHERE source = ? ORDER BY entity, language_id', [$source]);
        } catch (Throwable) {
            return [];
        }
        foreach ($rows as $r) {
            yield self::entryOf($r);
        }
    }

    /**
     * Recalculate all entries of a source. Returns the number of addresses.
     *
     * @param bool $notify trigger the extension point RoutesRebuilt
     */
    public static function rebuildSource(string $key, bool $notify = true): int
    {
        $source = Sources::get($key);
        $sql = Sql::factory();
        $old = [];
        foreach ($sql->getArray('SELECT entity, language_id, path, site FROM ' . self::ENTRY_TABLE . ' WHERE source = ?', [$key]) as $r) {
            $old[$r['entity'] . '|' . $r['language_id']] = [(string) $r['path'], (string) $r['site']];
        }
        $taken = self::takenPaths($key);
        $new = [];
        $changes = [];
        foreach (null !== $source ? $source->entries() : [] as $e) {
            $path = self::entryPathFor($e, $taken);
            if (null === $path) {
                continue;
            }
            $k = $e->id . '|' . $e->languageId;
            $new[$k] = true;
            $site = self::site($e->articleId, $e->languageId) ?? Site::MAIN;
            self::store($e, $path, $site);
            if (isset($old[$k]) && [$path, $site] !== $old[$k]) {
                $changes[] = ['target' => 'route://' . $key . '/' . $e->id, 'lang' => $e->languageId, 'old' => $old[$k][0], 'new' => $path, 'site' => $site, 'oldSite' => $old[$k][1], 'online' => true];
            }
        }
        foreach ($old as $k => $_) {
            if (!isset($new[$k])) {
                [$id, $lang] = explode('|', $k);
                $sql->setQuery('DELETE FROM ' . self::ENTRY_TABLE . ' WHERE source = ? AND entity = ? AND language_id = ?', [$key, $id, (int) $lang]);
            }
        }
        unset(self::$entries[$key]);
        self::writeEntryCache($key);
        Redirects::pathsChanged($changes);
        if ($notify) {
            Extension::dispatch(new RoutesRebuilt($key));
        }

        return count($new);
    }

    /** Store or recalculate single entries (e.g. after saving a record) */
    public static function put(RouteEntry ...$entries): void
    {
        $touched = [];
        foreach ($entries as $e) {
            $taken = self::takenPaths($e->source, $e);
            $old = self::entryPath($e->source, $e->id, $e->languageId);
            $oldSite = self::entrySite($e->source, $e->id, $e->languageId);
            $path = self::entryPathFor($e, $taken);
            if (null === $path) {
                continue;
            }
            $site = self::site($e->articleId, $e->languageId) ?? Site::MAIN;
            self::store($e, $path, $site);
            if (null !== $old && [$old, $oldSite] !== [$path, $site]) {
                Redirects::pathsChanged([['target' => 'route://' . $e->source . '/' . $e->id, 'lang' => $e->languageId, 'old' => $old, 'new' => $path, 'site' => $site, 'oldSite' => $oldSite ?? $site, 'online' => true]]);
            }
            $touched[$e->source] = true;
        }
        foreach ($touched as $source => $_) {
            unset(self::$entries[$source]);
            self::writeEntryCache($source);
        }
    }

    /** Remove an entry (all languages or one) */
    public static function remove(string $source, string $id, ?int $languageId = null): void
    {
        Sql::factory()->setQuery('DELETE FROM ' . self::ENTRY_TABLE . ' WHERE source = ? AND entity = ?' . (null !== $languageId ? ' AND language_id = ?' : ''),
            null !== $languageId ? [$source, $id, $languageId] : [$source, $id]);
        unset(self::$entries[$source]);
        self::writeEntryCache($source);
    }

    /** Path of an entry: page + slug, unique against pages and other entries; null = page without address */
    private static function entryPathFor(RouteEntry $e, array &$taken): ?string
    {
        $page = self::path($e->articleId, $e->languageId);
        if (null === $page) {
            return null;
        }
        $site = self::site($e->articleId, $e->languageId) ?? Site::MAIN;
        $base = ('' !== $page ? $page . '/' : '') . self::slugifyPath($e->slug, $e->languageId);
        $path = $base;
        for ($n = 2; isset($taken[$site][$e->languageId][mb_strtolower($path)]); ++$n) {
            $path = $base . '-' . $n;
        }
        $taken[$site][$e->languageId][mb_strtolower($path)] = true;

        return $path;
    }

    /**
     * Occupied paths (lower case): pages and entries of other sources or other entries of the same source.
     *
     * @return array<string, array<int, array<string, true>>> website => language => path
     */
    private static function takenPaths(string $source, ?RouteEntry $except = null): array
    {
        $taken = [];
        foreach (self::pages() as $byLang) {
            foreach ($byLang as $lang => $r) {
                $taken[$r[3]][$lang][mb_strtolower($r[1])] = true;
            }
        }
        $sql = Sql::factory();
        $rows = null === $except
            ? $sql->getArray('SELECT site, language_id, path FROM ' . self::ENTRY_TABLE . ' WHERE source <> ?', [$source])
            : $sql->getArray('SELECT site, language_id, path FROM ' . self::ENTRY_TABLE . ' WHERE NOT (source = ? AND entity = ? AND language_id = ?)', [$source, $except->id, $except->languageId]);
        foreach ($rows as $r) {
            $taken[(string) $r['site']][(int) $r['language_id']][mb_strtolower((string) $r['path'])] = true;
        }

        return $taken;
    }

    private static function store(RouteEntry $e, string $path, string $site): void
    {
        Sql::factory()->setQuery('INSERT INTO ' . self::ENTRY_TABLE . ' (source, entity, language_id, site, article_id, slug, path, params, modified, sitemap, images, valid_from, valid_until, noindex, canonical)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE site = VALUES(site), article_id = VALUES(article_id), slug = VALUES(slug), path = VALUES(path), params = VALUES(params),
                modified = VALUES(modified), sitemap = VALUES(sitemap), images = VALUES(images), valid_from = VALUES(valid_from),
                valid_until = VALUES(valid_until), noindex = VALUES(noindex), canonical = VALUES(canonical)', [
            $e->source, $e->id, $e->languageId, $site, $e->articleId, mb_substr($e->slug, 0, 191), $path,
            json_encode($e->params, JSON_UNESCAPED_UNICODE), $e->modified, $e->sitemap ? 1 : 0, json_encode($e->images, JSON_UNESCAPED_UNICODE),
            $e->validFrom, $e->validUntil, $e->noindex ? 1 : 0, mb_substr($e->canonical, 0, 500),
        ]);
    }

    /** @param array<string, mixed> $r */
    private static function entryOf(array $r): RouteEntry
    {
        $params = json_decode((string) ($r['params'] ?? ''), true);
        $images = json_decode((string) ($r['images'] ?? ''), true);

        return new RouteEntry((string) $r['source'], (string) $r['entity'], (int) $r['language_id'], (int) $r['article_id'], (string) $r['slug'],
            is_array($params) ? $params : [], null !== $r['modified'] ? (int) $r['modified'] : null, (bool) $r['sitemap'], is_array($images) ? $images : [], (string) $r['path'],
            null !== $r['valid_from'] ? (int) $r['valid_from'] : null, null !== $r['valid_until'] ? (int) $r['valid_until'] : null, (string) $r['site'],
            (bool) $r['noindex'], (string) $r['canonical']);
    }

    // ------------------------------------------------------------------ Cache

    /**
     * Volatile mode: no cache files are read or written, addresses come from the database and stay in memory – for
     * changes inside a transaction that is rolled back afterwards (e.g. a guest demo). Leaving it resets the memory.
     */
    public static function volatile(bool $on): void
    {
        self::$volatile = $on;
        self::reset();
    }

    /** Forget the stored addresses in memory (e.g. after changes by another process) */
    public static function reset(): void
    {
        self::$pages = self::$byPath = null;
        self::$entries = [];
    }

    /** Discard the cache of the pages (after rebuilding) */
    private static function invalidate(): void
    {
        self::reset();
        self::write('pages.php', null);
    }

    /** @return array<int, array<int, array{0: string, 1: string, 2: bool, 3: string, 4: int|null}>> */
    private static function pages(): array
    {
        if (null !== self::$pages) {
            return self::$pages;
        }
        $cached = self::read('pages.php');
        if (null !== $cached) {
            return self::$pages = $cached;
        }
        $out = [];
        try {
            foreach (Sql::factory()->getArray('SELECT r.article_id, r.language_id, r.site, r.slug, r.path, r.forward_id, c.id AS category FROM ' . self::TABLE . ' r LEFT JOIN rex_category c ON c.id = r.article_id') as $r) {
                $out[(int) $r['article_id']][(int) $r['language_id']] = [(string) $r['slug'], (string) $r['path'], null !== $r['category'] && '' !== (string) $r['path'], (string) $r['site'],
                    null !== $r['forward_id'] ? (int) $r['forward_id'] : null];
            }
        } catch (Throwable) {
            return self::$pages = [];   // Table not created yet
        }
        self::write('pages.php', $out);

        return self::$pages = $out;
    }

    /** @return array<string, array<int, array<string, int>>> */
    private static function byPath(): array
    {
        if (null === self::$byPath) {
            self::$byPath = [];
            foreach (self::pages() as $id => $byLang) {
                foreach ($byLang as $lang => $r) {
                    self::$byPath[$r[3]][$lang][$r[1]] = $id;
                }
            }
        }

        return self::$byPath;
    }

    /** @return array<string, array<int, array{0: string, 1: int, 2: string}>> */
    private static function entriesOf(string $source): array
    {
        if (isset(self::$entries[$source])) {
            return self::$entries[$source];
        }
        $file = 'entries.' . self::fileKey($source) . '.php';
        $cached = self::read($file);
        if (null !== $cached) {
            return self::$entries[$source] = $cached;
        }

        return self::$entries[$source] = self::writeEntryCache($source);
    }

    /** @return array<string, array<int, array{0: string, 1: int, 2: string}>> */
    private static function writeEntryCache(string $source): array
    {
        $out = [];
        try {
            foreach (Sql::factory()->getArray('SELECT entity, language_id, path, article_id, site FROM ' . self::ENTRY_TABLE . ' WHERE source = ?', [$source]) as $r) {
                $out[(string) $r['entity']][(int) $r['language_id']] = [(string) $r['path'], (int) $r['article_id'], (string) $r['site']];
            }
        } catch (Throwable) {
            return [];
        }
        self::write('entries.' . self::fileKey($source) . '.php', $out);

        return $out;
    }

    private static function fileKey(string $source): string
    {
        return (string) preg_replace('~[^a-z0-9_-]+~i', '_', $source);
    }

    private static function cacheFile(string $name): string
    {
        return Path::addonCache('routes', $name);
    }

    private static function read(string $name): ?array
    {
        if (!Router::config()->cache || self::$volatile) {
            return null;
        }
        $file = self::cacheFile($name);
        if (!is_file($file)) {
            return null;
        }
        $data = @include $file;

        return is_array($data) ? $data : null;
    }

    /** Write or delete (null) the cache file */
    private static function write(string $name, ?array $data): void
    {
        if (!Router::config()->cache || self::$volatile) {
            return;
        }
        $file = self::cacheFile($name);
        if (null === $data) {
            File::delete($file);
        } else {
            File::put($file, '<?php return ' . var_export($data, true) . ";\n");
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
}
