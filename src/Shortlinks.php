<?php

namespace Klxm\Routes;

use DateTimeImmutable;
use InvalidArgumentException;
use Klxm\Routes\ExtensionPoint\ShortlinkAdded;
use Klxm\Routes\ExtensionPoint\ShortlinkDeleted;
use Klxm\Routes\ExtensionPoint\ShortlinkPath;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\YRewrite;

use function strlen;

/**
 * Short addresses such as /sommerfest or /k7m2p for print, social media and campaigns. They are redirect rules with
 * origin "short" and code 302 – the target can change later and every click is counted.
 *
 * @internal
 */
final class Shortlinks
{
    public const string ORIGIN = 'short';

    /** Without look-alikes (0/o, 1/l/i) – codes are typed from print */
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return list<Shortlink> shortlinks to this target (e.g. redaxo://5@1), newest first */
    public static function forTarget(string $target): array
    {
        $rows = Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' WHERE origin = ? AND target = ? ORDER BY id DESC', [self::ORIGIN, $target]);

        return array_map(Shortlink::fromRow(...), $rows);
    }

    /**
     * @param string $path wished address ("Sommerfest 2027" → /sommerfest-2027); empty = a free random code
     * @throws InvalidArgumentException if the address is taken by a page or another rule
     */
    public static function create(string $path, string $target, ?DateTimeImmutable $expires = null, string $note = '', string $site = ''): Shortlink
    {
        $generated = '' === trim($path, " /\t");
        $path = $generated ? self::freeCode($site) : '/' . self::slug($path);
        $path = Redirects::normalize((string) Extension::dispatch(new ShortlinkPath($path, $target, $generated)));
        if ('/' === $path || !self::isFree($path, $site)) {
            throw new InvalidArgumentException($path);
        }
        $id = Redirects::save(['source' => $path, 'target' => $target, 'code' => 302, 'note' => $note, 'origin' => self::ORIGIN, 'site' => $site, 'expires' => $expires?->format('Y-m-d')]);

        $link = Shortlink::fromRow(Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' WHERE id = ?', [$id])[0]);
        Extension::dispatch(new ShortlinkAdded($link));

        return $link;
    }

    /** Shortlink of this target at this address (ids change in a rolled back demo, addresses do not) */
    public static function find(string $path, string $target): ?Shortlink
    {
        $row = Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' WHERE origin = ? AND target = ? AND source_hash = ? AND wildcard = 0 LIMIT 1',
            [self::ORIGIN, $target, sha1(Redirects::key(Redirects::normalize($path)))])[0] ?? null;

        return null !== $row ? Shortlink::fromRow($row) : null;
    }

    /** Deletes a shortlink of this target (only shortlinks, only of this target) */
    public static function delete(int $id, string $target): void
    {
        $row = Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' WHERE id = ? AND origin = ? AND target = ?', [$id, self::ORIGIN, $target])[0] ?? null;
        if (null === $row) {
            return;
        }
        Sql::factory()->setQuery('DELETE FROM ' . Redirects::TABLE . ' WHERE id = ?', [$id]);
        Extension::dispatch(new ShortlinkDeleted(Shortlink::fromRow($row)));
    }

    /** Neither a page nor an existing rule */
    public static function isFree(string $path, string $site = ''): bool
    {
        if ('' === trim($path, '/')) {
            return false;
        }
        foreach ('' === $site ? Website::domains() : array_filter([YRewrite::getDomainByName($site)]) as $domain) {
            if (null !== Website::find($path, $domain) || Redirects::exists($path, $domain->getName())) {
                return false;
            }
        }

        return true;
    }

    private static function slug(string $path): string
    {
        $parts = array_map(static fn (string $p): string => trim(YRewrite::getScheme()->normalize($p, Language::getStartId()), '-'), explode('/', $path));

        return implode('/', array_filter($parts, static fn (string $p): bool => '' !== $p));
    }

    private static function freeCode(string $site): string
    {
        for ($length = 5;; ++$length) {
            for ($try = 0; $try < 10; ++$try) {
                $code = '/';
                for ($i = 0; $i < $length; ++$i) {
                    $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
                }
                if (self::isFree($code, $site)) {
                    return $code;
                }
            }
        }
    }
}
