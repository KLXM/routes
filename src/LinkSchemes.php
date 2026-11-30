<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesLinkScheme;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Language\Language;
use Throwable;

use function preg_match;
use function str_starts_with;
use function trim;

/**
 * Link schemes ({@see AsRoutesLinkScheme}) and the targets of redirects, canonical fields and page redirects:
 * a link scheme (`redaxo://12`), a path (`/kontakt`) or an absolute address (`https://…`).
 */
final class LinkSchemes
{
    /** @var array<string, array{0: LinkScheme, 1: string}>|null scheme => [instance, label] */
    private static ?array $schemes = null;

    /** @return array<string, string> scheme => label */
    public static function all(): array
    {
        $out = [];
        foreach (self::load() as $scheme => [, $label]) {
            $out[$scheme] = '' !== $label ? $label : $scheme;
        }

        return $out;
    }

    public static function has(string $scheme): bool
    {
        return isset(self::load()[$scheme]);
    }

    /**
     * Address of a target – null if it doesn't exist (offline page, deleted file …) or is no valid target.
     *
     * @param string $rest replaces „*“ in paths and absolute addresses (wildcard redirects)
     */
    public static function url(string $target, ?int $languageId = null, string $rest = ''): ?string
    {
        $t = trim($target);
        $lang = $languageId ?? Language::getCurrentId();
        if (preg_match('~^([a-z][a-z0-9-]*)://(.*)$~s', $t, $m) && isset(self::load()[$m[1]])) {
            try {
                return self::load()[$m[1]][0]->url($m[2], $lang);
            } catch (Throwable) {
                return null;
            }
        }
        if (preg_match('~^https?://~i', $t)) {
            return str_replace('*', $rest, $t);
        }
        if (str_starts_with($t, '/') && !str_starts_with($t, '//')) {
            return Website::base() . str_replace('*', $rest, $t);
        }

        return null;
    }

    /** Is the target valid (known scheme, path or http(s) address)? */
    public static function valid(string $target): bool
    {
        $t = trim($target);
        if (preg_match('~^([a-z][a-z0-9-]*)://~', $t, $m)) {
            return isset(self::load()[$m[1]]) || 'http' === $m[1] || 'https' === $m[1];
        }

        return str_starts_with($t, '/') && !str_starts_with($t, '//');
    }

    /** @return array<string, array{0: LinkScheme, 1: string}> */
    private static function load(): array
    {
        if (null !== self::$schemes) {
            return self::$schemes;
        }
        self::$schemes = [];
        try {
            foreach (ClassDiscovery::getInstance()->discoverByAttribute(AsRoutesLinkScheme::class, LinkScheme::class) as $class => $attr) {
                if (preg_match('~^[a-z][a-z0-9-]{0,31}$~', $attr->scheme) && !isset(self::$schemes[$attr->scheme])) {
                    self::$schemes[$attr->scheme] = [new $class(), $attr->label];
                }
            }
        } catch (Throwable) {
            // class discovery not available (setup)
        }

        return self::$schemes;
    }
}
