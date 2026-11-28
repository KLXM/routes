<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesSource;
use Redaxo\Core\ClassDiscovery;
use Throwable;

/**
 * All sources of custom URLs: found via #[AsRoutesSource] (the core's class discovery) and registered via add().
 */
final class Sources
{
    /** @var array<string, RouteSource>|null */
    private static ?array $all = null;

    /** @var list<RouteSource> */
    private static array $added = [];

    public static function add(RouteSource $source): void
    {
        self::$added[] = $source;
        self::$all = null;
    }

    /** @return array<string, RouteSource> Kennung => Quelle */
    public static function all(): array
    {
        if (null !== self::$all) {
            return self::$all;
        }
        $all = [];
        foreach (ProfileSource::all() as $p) {
            $all[$p->key()] = $p;   // profiles of the interface – classes with the same key win
        }
        try {
            foreach (ClassDiscovery::getInstance()->discoverByAttribute(AsRoutesSource::class, RouteSource::class) as $class => $_) {
                $s = new $class();
                $all[$s->key()] = $s;
            }
        } catch (Throwable) {
            // class discovery not available (setup)
        }
        foreach (self::$added as $s) {
            $all[$s->key()] = $s;
        }

        return self::$all = $all;
    }

    public static function reset(): void
    {
        self::$all = null;
    }

    public static function get(string $key): ?RouteSource
    {
        return self::all()[$key] ?? null;
    }
}
