<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesDomain;
use Redaxo\Core\ClassDiscovery;
use TypeError;
use Yakamara\YRewrite\Domain;

use function get_object_vars;
use function property_exists;

/** Settings per domain: class › backend › defaults */
final class Settings
{
    private const string CONFIG = 'domains';

    /** @var array<string, DomainDefinition>|null */
    private static ?array $code = null;

    /** @var array<string, DomainSettings> */
    private static array $loaded = [];

    public static function of(Domain $domain): DomainSettings
    {
        $name = $domain->getName();
        if (isset(self::$loaded[$name])) {
            return self::$loaded[$name];
        }
        $s = new DomainSettings();
        foreach ((array) (((array) RoutesAddon::instance()->getConfig(self::CONFIG, []))[$name] ?? []) as $key => $value) {
            if (property_exists($s, (string) $key)) {
                try {
                    $s->$key = $value;
                } catch (TypeError) {
                    // stored by another version: keep the default
                }
            }
        }
        self::definition($name)?->settings($s);

        return self::$loaded[$name] = $s;
    }

    public static function fixed(string $domain): bool
    {
        return null !== self::definition($domain);
    }

    public static function save(string $domain, DomainSettings $s): void
    {
        if ($s->indexNow && '' === $s->indexNowKey) {
            $s->indexNowKey = IndexNow::newKey();
        }
        RoutesAddon::instance()->setConfig(self::CONFIG, [...(array) RoutesAddon::instance()->getConfig(self::CONFIG, []), $domain => get_object_vars($s)]);
        self::$loaded = [];
    }

    private static function definition(string $domain): ?DomainDefinition
    {
        if (null === self::$code) {
            self::$code = [];
            foreach (ClassDiscovery::getInstance()->discoverByAttribute(AsRoutesDomain::class, DomainDefinition::class) as $class => $attribute) {
                self::$code[$attribute->domain] = new $class();
            }
        }

        return self::$code[$domain] ?? self::$code['*'] ?? null;
    }
}
