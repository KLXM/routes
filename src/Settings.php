<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesDomain;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\MediaPool\Media;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use TypeError;
use Yakamara\YRewrite\Domain;

use function get_object_vars;
use function is_string;
use function property_exists;

/** Settings per domain: class › backend › defaults */
final class Settings
{
    private const string CONFIG = 'domains';
    private const string SCHEME = 'scheme';
    private const string APP = 'app';
    private const string APP_LANGUAGE = 'app_language';

    /** @var array<string, DomainDefinition>|null */
    private static ?array $code = null;

    /** @var array<string, object> */
    private static array $loaded = [];

    public static function of(Domain $domain): DomainSettings
    {
        $name = $domain->getName();

        return self::$loaded[self::CONFIG . '|' . $name] ??= self::load(self::CONFIG, $name, new DomainSettings(), static fn (DomainDefinition $d, DomainSettings $s) => $d->settings($s));
    }

    public static function scheme(string $domain): SchemeSettings
    {
        return self::$loaded[self::SCHEME . '|' . $domain] ??= self::load(self::SCHEME, $domain, new SchemeSettings(), static fn (DomainDefinition $d, SchemeSettings $s) => $d->scheme($s));
    }

    public static function app(string $domain): AppSettings
    {
        return self::$loaded[self::APP . '|' . $domain] ??= self::load(self::APP, $domain, new AppSettings(), static fn (DomainDefinition $d, AppSettings $s) => $d->app($s));
    }

    public static function appLanguage(string $domain, int $languageId): AppLanguage
    {
        $key = $domain . '|' . $languageId;

        return self::$loaded[self::APP_LANGUAGE . '|' . $key] ??= self::load(self::APP_LANGUAGE, $key, new AppLanguage(), static fn (DomainDefinition $d, AppLanguage $s) => $d->appLanguage($s, $languageId), $domain);
    }

    /**
     * Is the section fixed in code ({@see AsRoutesDomain})? `domains` for {@see DomainSettings}, `scheme`, `app` (with
     * the languages).
     */
    public static function fixed(string $domain, string $section = self::CONFIG): bool
    {
        $definition = self::definition($domain);
        if (null === $definition || self::CONFIG === $section) {
            return null !== $definition;
        }
        $method = new ReflectionMethod($definition, self::SCHEME === $section ? 'scheme' : 'app');
        $language = new ReflectionMethod($definition, 'appLanguage');

        return DomainDefinition::class !== $method->getDeclaringClass()->name
            || self::APP === $section && DomainDefinition::class !== $language->getDeclaringClass()->name;
    }

    public static function save(string $domain, DomainSettings $s): void
    {
        if ($s->indexNow && '' === $s->indexNowKey) {
            $s->indexNowKey = IndexNow::newKey();
        }
        self::store(self::CONFIG, $domain, $s);
    }

    public static function saveScheme(string $domain, SchemeSettings $s): void
    {
        self::store(self::SCHEME, $domain, $s);
    }

    public static function saveApp(string $domain, AppSettings $s): void
    {
        self::store(self::APP, $domain, $s);
    }

    public static function saveAppLanguage(string $domain, int $languageId, AppLanguage $s): void
    {
        self::store(self::APP_LANGUAGE, $domain . '|' . $languageId, $s);
    }

    /**
     * Uses other scheme settings for a domain until {@see reset()} (preview of the URL scheme).
     *
     * @internal SchemeChange
     */
    public static function tryScheme(string $domain, SchemeSettings $s): void
    {
        self::$loaded[self::SCHEME . '|' . $domain] = $s;
    }

    /** @internal */
    public static function reset(): void
    {
        self::$loaded = [];
        self::$code = null;
    }

    /**
     * @template T of object
     * @param T $s
     * @param callable(DomainDefinition, T): void $apply
     * @return T
     */
    private static function load(string $config, string $key, object $s, callable $apply, ?string $domain = null): object
    {
        foreach ((array) (((array) RoutesAddon::instance()->getConfig($config, []))[$key] ?? []) as $name => $value) {
            $name = (string) $name;
            if (!property_exists($s, $name)) {
                continue;
            }
            if (is_string($value) && self::isMedia($s, $name)) {
                $value = '' === $value ? null : Media::get($value);
            }
            try {
                $s->$name = $value;
            } catch (TypeError) {
                // stored by another version: keep the default
            }
        }
        $definition = self::definition($domain ?? $key);
        if (null !== $definition) {
            $apply($definition, $s);
        }

        return $s;
    }

    private static function store(string $config, string $key, object $s): void
    {
        $values = get_object_vars($s);
        foreach ($values as $name => $value) {
            if ($value instanceof Media) {
                $values[$name] = $value->fileName;
            } elseif (null === $value && self::isMedia($s, $name)) {
                $values[$name] = '';
            }
        }
        RoutesAddon::instance()->setConfig($config, [...(array) RoutesAddon::instance()->getConfig($config, []), $key => $values]);
        self::$loaded = [];
    }

    private static function isMedia(object $s, string $property): bool
    {
        $type = new ReflectionProperty($s, $property)->getType();

        return $type instanceof ReflectionNamedType && Media::class === $type->getName();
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
