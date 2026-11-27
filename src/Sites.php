<?php

namespace Klxm\Routes;

use InvalidArgumentException;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Language\Language;
use RuntimeException;
use Throwable;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_int;
use function json_decode;
use function json_encode;
use function preg_match;
use function preg_replace;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trim;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Websites and domains – from the database (interfaces) and from code ({@see AsSite}, wins for the same key).
 *
 * Without any entry there is one website ({@see Site::MAIN}) with all languages under the requested address.
 * Another website only takes over its pages once it has a domain (primary or variant) – before, its pages stay on the
 * main website, so setting up a website never makes pages unreachable.
 */
final class Sites
{
    public const string TABLE = 'rex_routes_site';
    public const string DOMAIN_TABLE = 'rex_routes_domain';
    public const string KEY_PATTERN = '~^[a-z0-9][a-z0-9_-]{0,63}$~';

    /** @var array<string, Site>|null */
    private static ?array $sites = null;

    /** @var list<Domain>|null */
    private static ?array $domains = null;

    // ------------------------------------------------------------------ Websites

    /** @return array<string, Site> key => website, main website first */
    public static function all(): array
    {
        self::load();

        return self::$sites ?? [];
    }

    public static function get(string $key): ?Site
    {
        return self::all()[$key] ?? null;
    }

    public static function main(): Site
    {
        return self::all()[Site::MAIN];
    }

    /** Does the website own pages (has a domain)? The main website always does. */
    public static function isActive(Site $site): bool
    {
        if ($site->isMain()) {
            return true;
        }
        foreach (self::domains() as $d) {
            if ($d->site === $site->key && DomainRole::Alias !== $d->role) {
                return true;
            }
        }

        return false;
    }

    /**
     * Website a page belongs to: the one with the deepest start point above (or at) the page. Mirroring websites own
     * no pages, inactive ones neither.
     *
     * @param list<int> $ancestors parent categories of the page (Article::$path)
     */
    public static function owner(int $articleId, array $ancestors): Site
    {
        $best = null;
        $depth = -1;
        foreach (self::all() as $site) {
            if ($site->isMain() || $site->mirror || $site->root < 1 || !self::isActive($site)) {
                continue;
            }
            $pos = $site->root === $articleId ? count($ancestors) : array_search($site->root, $ancestors, true);
            if (false === $pos || ($site->single && $site->root !== $articleId) || $pos <= $depth) {
                continue;
            }
            $best = $site;
            $depth = $pos;
        }

        return $best ?? self::main();
    }

    /**
     * Start points of the other websites that own pages (for menus of the main website: leave them out).
     *
     * @return list<int>
     */
    public static function foreignRoots(Site $except): array
    {
        $out = [];
        foreach (self::all() as $site) {
            if ($site->key !== $except->key && !$site->isMain() && !$site->mirror && $site->root > 0 && self::isActive($site)) {
                $out[] = $site->root;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ Domains

    /** @return list<Domain> */
    public static function domains(): array
    {
        self::load();

        return self::$domains ?? [];
    }

    public static function forHost(string $host): ?Domain
    {
        $host = self::host($host);
        foreach (self::domains() as $d) {
            if ($d->host === $host) {
                return $d;
            }
        }

        return null;
    }

    /**
     * Primary domain of a website for a language: a domain for exactly this language, then one whose first language it
     * is, then one that lists it, then the general one (all languages).
     */
    public static function primary(Site $site, ?int $languageId = null): ?Domain
    {
        $best = null;
        $rank = 0;
        $first = null;
        foreach (self::domains() as $d) {
            if ($d->site !== $site->key || DomainRole::Primary !== $d->role) {
                continue;
            }
            $first ??= $d;
            $r = match (true) {
                null !== $languageId && [$languageId] === $d->languages => 4,
                null !== $languageId && $d->defaultLanguage() === $languageId => 3,
                null !== $languageId && in_array($languageId, $d->languages, true) => 2,
                [] === $d->languages => 1,
                default => 0,
            };
            if ($r > $rank) {
                $best = $d;
                $rank = $r;
            }
        }

        return $best ?? $first;   // no domain lists the language: the website's first primary domain
    }

    /** @return list<Domain> */
    public static function domainsOf(Site $site): array
    {
        return array_values(array_filter(self::domains(), static fn (Domain $d): bool => $d->site === $site->key));
    }

    // ------------------------------------------------------------------ Languages in the address

    /** Language without prefix on a domain: the domain's language, else the website's default language */
    public static function hostLanguage(Site $site, ?Domain $domain): int
    {
        return null !== $domain && null !== $domain->defaultLanguage() && $domain->site === $site->key ? $domain->defaultLanguage() : $site->defaultLanguage();
    }

    /** Language prefix of an address: '' or e.g. '/en' (own prefix from the settings) */
    public static function prefix(Site $site, int $languageId, ?Domain $domain): string
    {
        if ($languageId === self::hostLanguage($site, $domain) || Language::count() < 2) {
            return '';
        }

        return '/' . ($site->settings->prefixes[$languageId] ?? Language::get($languageId)->code ?? (string) $languageId);
    }

    /**
     * Language of a path from its prefix and the path without prefix and outer slashes.
     *
     * @return array{0: int, 1: string}
     */
    public static function splitLanguage(string $path, Site $site, ?Domain $domain): array
    {
        $rest = trim($path, '/');
        $first = strtolower(explode('/', $rest, 2)[0]);
        if ('' !== $first && Language::count() > 1) {
            foreach ($site->languageIds() as $id) {
                $p = self::prefix($site, $id, $domain);
                if ('' !== $p && substr($p, 1) === $first) {
                    return [$id, (string) substr($rest, strlen($first) + 1)];
                }
            }
        }

        return [self::hostLanguage($site, $domain), $rest];
    }

    // ------------------------------------------------------------------ Hosts

    /** Host without scheme, path and port, lowercase */
    public static function host(string $h): string
    {
        $h = strtolower(trim($h));
        $h = (string) preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $h);

        return trim((string) preg_replace('~[/:?#].*$~', '', $h), '.');
    }

    /** Local development address – never redirected */
    public static function isLocal(string $host): bool
    {
        $h = self::host($host);

        return 'localhost' === $h || str_ends_with($h, '.localhost') || str_ends_with($h, '.test') || str_starts_with($h, '127.') || '::1' === $h || '[::1]' === $h;
    }

    // ------------------------------------------------------------------ Storage

    /** Save a website from the database (not one from code) */
    public static function save(Site $site): void
    {
        if (!preg_match(self::KEY_PATTERN, $site->key)) {
            throw new InvalidArgumentException('Ungültige Kennung „' . $site->key . '“.');
        }
        if (self::get($site->key)?->isCode()) {
            throw new RuntimeException('Die Website „' . $site->key . '“ ist im Code festgelegt.');
        }
        Sql::factory()->setQuery(
            'INSERT INTO ' . self::TABLE . ' (`key`, name, root_id, single, mirror, notfound_id, languages, settings) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name = VALUES(name), root_id = VALUES(root_id), single = VALUES(single), mirror = VALUES(mirror),
             notfound_id = VALUES(notfound_id), languages = VALUES(languages), settings = VALUES(settings)',
            [$site->key, $site->name, $site->isMain() ? 0 : $site->root, $site->single ? 1 : 0, $site->mirror ? 1 : 0, $site->notFound,
                implode(',', $site->languages), json_encode($site->settings->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        );
        self::changed();
    }

    public static function delete(string $key): void
    {
        if (Site::MAIN === $key || self::get($key)?->isCode()) {
            throw new RuntimeException('Diese Website lässt sich nicht löschen.');
        }
        Sql::factory()->setQuery('DELETE FROM ' . self::TABLE . ' WHERE `key` = ?', [$key]);
        Sql::factory()->setQuery('DELETE FROM ' . self::DOMAIN_TABLE . ' WHERE site = ?', [$key]);
        self::changed();
    }

    /** Save a domain (id 0 = new); returns the ID */
    public static function saveDomain(Domain $d): int
    {
        $host = self::host($d->host);
        if ('' === $host || !preg_match('~^[a-z0-9.-]+$~', $host)) {
            throw new InvalidArgumentException('Bitte eine Domain wie „www.beispiel.de“ angeben.');
        }
        $site = self::get($d->site) ?? throw new InvalidArgumentException('Unbekannte Website „' . $d->site . '“.');
        if ($site->isCode()) {
            throw new RuntimeException('Die Domains der Website „' . $site->key . '“ sind im Code festgelegt.');
        }
        $sql = Sql::factory();
        if ([] !== $sql->getArray('SELECT id FROM ' . self::DOMAIN_TABLE . ' WHERE host = ? AND id <> ?', [$host, $d->id])) {
            throw new InvalidArgumentException('Die Domain „' . $host . '“ ist schon eingetragen.');
        }
        $sql->setTable(self::DOMAIN_TABLE)->setValues([
            'host' => $host, 'site' => $site->key, 'role' => $d->role->value,
            'languages' => DomainRole::Alias === $d->role ? '' : implode(',', $d->languages), 'https' => $d->https ? 1 : 0,
        ]);
        if ($d->id > 0) {
            $sql->setWhere(['id' => $d->id])->update();
            $id = $d->id;
        } else {
            $sql->insert();
            $id = (int) $sql->getLastId();
        }
        self::changed();

        return $id;
    }

    public static function deleteDomain(int $id): void
    {
        Sql::factory()->setQuery('DELETE FROM ' . self::DOMAIN_TABLE . ' WHERE id = ?', [$id]);
        self::changed();
    }

    /** After changes: forget the cache and rebuild the addresses (pages may change their website) */
    private static function changed(): void
    {
        self::reset();
        Routes::rebuild(true);
    }

    public static function reset(): void
    {
        self::$sites = null;
        self::$domains = null;
    }

    private static function load(): void
    {
        if (null !== self::$sites) {
            return;
        }
        $sites = [Site::MAIN => new Site(Site::MAIN, 'Website')];
        $domains = [];
        try {
            foreach (Sql::factory()->getArray('SELECT * FROM ' . self::TABLE . ' ORDER BY prio, name') as $r) {
                $site = self::fromRow($r);
                if (null !== $site) {
                    $sites[$site->key] = $site;
                }
            }
            foreach (Sql::factory()->getArray('SELECT * FROM ' . self::DOMAIN_TABLE . ' ORDER BY id') as $r) {
                $role = DomainRole::tryFrom((string) $r['role']);
                $host = self::host((string) $r['host']);
                if (null !== $role && '' !== $host) {
                    $langs = array_values(array_filter(array_map('intval', explode(',', (string) ($r['languages'] ?? '')))));
                    $domains[] = new Domain($host, (string) $r['site'], $role, $langs, (bool) $r['https'], (int) $r['id']);
                }
            }
        } catch (Throwable) {
            // tables not created yet
        }
        foreach (self::fromCode() as [$site, $siteDomains]) {
            $sites[$site->key] = $site;
            $domains = [...array_filter($domains, static fn (Domain $d): bool => $d->site !== $site->key), ...$siteDomains];
        }
        // domains of unknown websites belong to the main website
        $domains = array_map(static fn (Domain $d): Domain => isset($sites[$d->site]) ? $d : new Domain($d->host, Site::MAIN, $d->role, $d->languages, $d->https, $d->id), $domains);
        self::$sites = $sites;
        self::$domains = array_values($domains);
    }

    /** @param array<string, mixed> $r */
    private static function fromRow(array $r): ?Site
    {
        $key = (string) $r['key'];
        if (!preg_match(self::KEY_PATTERN, $key)) {
            return null;
        }
        $settings = json_decode((string) ($r['settings'] ?? ''), true);

        return new Site(
            $key,
            (string) $r['name'],
            Site::MAIN === $key ? 0 : (int) $r['root_id'],
            (bool) $r['single'],
            Site::MAIN !== $key && (bool) $r['mirror'],
            $r['notfound_id'] ? (int) $r['notfound_id'] : null,
            array_values(array_filter(array_map('intval', explode(',', (string) $r['languages'])))),
            SiteSettings::fromArray(is_array($settings) ? $settings : []),
        );
    }

    /** @return list<array{0: Site, 1: list<Domain>}> */
    private static function fromCode(): array
    {
        $out = [];
        try {
            $found = ClassDiscovery::getInstance()->discoverByAttribute(AsSite::class, SiteDefinition::class);
        } catch (Throwable) {
            return [];
        }
        foreach ($found as $class => $attr) {
            if (!preg_match(self::KEY_PATTERN, $attr->key)) {
                continue;
            }
            try {
                $c = new $class()->config();
            } catch (Throwable) {
                continue;   // a broken class must not take the website down
            }
            $languages = is_array($c['languages'] ?? null) ? array_values(array_filter(array_map('intval', $c['languages']))) : [];
            $site = new Site(
                $attr->key,
                '' !== $attr->name ? $attr->name : $attr->key,
                Site::MAIN === $attr->key ? 0 : (int) ($c['root'] ?? 0),
                (bool) ($c['single'] ?? false),
                Site::MAIN !== $attr->key && (bool) ($c['mirror'] ?? false),
                isset($c['notfound']) ? (int) $c['notfound'] : null,
                $languages,
                SiteSettings::fromArray(is_array($c['settings'] ?? null) ? $c['settings'] : []),
                $class,
            );
            $domains = [];
            foreach (is_array($c['domains'] ?? null) ? $c['domains'] : [] as $k => $v) {
                $host = self::host(is_int($k) ? (string) $v : (string) $k);
                $o = is_array($v) ? $v : [];
                if ('' === $host) {
                    continue;
                }
                $langs = isset($o['languages']) ? array_values(array_map('intval', (array) $o['languages'])) : (isset($o['language']) ? [(int) $o['language']] : []);
                $domains[] = new Domain($host, $site->key, DomainRole::tryFrom((string) ($o['role'] ?? '')) ?? DomainRole::Primary, $langs, (bool) ($o['https'] ?? false));
            }
            $out[] = [$site, $domains];
        }

        return $out;
    }
}
