<?php

namespace Klxm\Routes;

use Redaxo\Core\Language\Language;
use Throwable;
use Yakamara\YRewrite\PathGenerator;
use Yakamara\YRewrite\YRewrite;

use function count;
use function ltrim;

/**
 * Changing the URL scheme of a domain: preview (old and new address, collisions) and saving with 301 redirects from the
 * old addresses ({@see Redirects}, origin `scheme`).
 */
final class SchemeChange
{
    /**
     * Addresses of a domain with other settings, without saving.
     *
     * @return list<array{id: int, language: int, old: string, new: string, collision: bool}>
     */
    public static function preview(string $domain, SchemeSettings $s): array
    {
        $old = YRewrite::getPathsByDomain($domain);
        try {
            Settings::tryScheme($domain, $s);
            $new = self::generate()[$domain] ?? [];
        } finally {
            Settings::reset();
        }
        $seen = [];
        foreach ($new as $paths) {
            foreach ($paths as $path) {
                $seen[$path] = ($seen[$path] ?? 0) + 1;
            }
        }
        $rows = [];
        foreach ($new as $id => $paths) {
            foreach ($paths as $language => $path) {
                $rows[] = [
                    'id' => (int) $id,
                    'language' => (int) $language,
                    'old' => '/' . ltrim((string) ($old[$id][$language] ?? ''), '/'),
                    'new' => '/' . ltrim((string) $path, '/'),
                    'collision' => ($seen[$path] ?? 0) > 1,
                ];
            }
        }

        return $rows;
    }

    /**
     * Saves the settings, renews yrewrite's addresses and adds 301 redirects for changed ones.
     *
     * @return int number of redirects added
     */
    public static function apply(string $domain, SchemeSettings $s): int
    {
        $old = YRewrite::getPathsByDomain($domain);
        Settings::saveScheme($domain, $s);
        YRewrite::generatePathFile([]);
        if (!$s->redirects) {
            return 0;
        }
        $added = 0;
        foreach (YRewrite::getPathsByDomain($domain) as $id => $paths) {
            foreach ($paths as $language => $path) {
                $before = (string) ($old[$id][$language] ?? '');
                if ('' === $before || $before === $path || Redirects::exists('/' . ltrim($before, '/'), self::site($domain))) {
                    continue;
                }
                try {
                    Redirects::save([
                        'source' => '/' . ltrim($before, '/'),
                        'target' => 'redaxo://' . $id . (count(Language::getAllIds()) > 1 ? '@' . $language : ''),
                        'code' => 301,
                        'site' => self::site($domain),
                        'origin' => 'scheme',
                        'note' => 'URL scheme',
                    ]);
                    ++$added;
                } catch (Throwable) {
                    // e.g. the old address is the new one of another page
                }
            }
        }

        return $added;
    }

    /** @return array<string, array<int, array<int, string>>> */
    private static function generate(): array
    {
        $scheme = YRewrite::getScheme();
        $map = [];
        foreach (YRewrite::getDomains() as $d) {
            foreach ($d->getClangs() as $clang) {
                $map[$d->getMountId()][$clang] = $d;
            }
        }
        $generator = new PathGenerator($scheme, $map, [], []);
        $generator->generateAll();

        return $generator->getPaths();
    }

    private static function site(string $domain): string
    {
        return 'default' === $domain ? '' : $domain;
    }
}
