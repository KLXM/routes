<?php

namespace Klxm\Routes;

use InvalidArgumentException;
use Override;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Translation\I18n;
use Throwable;

use function is_array;
use function json_decode;
use function json_encode;
use function preg_match;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * A table source from the interface (table rex_routes_profile) – the same possibilities as a class with attributes
 * ({@see TableSource}, {@see TableConfig::fromArray()}). A class with the same key wins.
 */
final class ProfileSource extends TableSource
{
    public const string TABLE = 'rex_routes_profile';

    public function __construct(
        private readonly string $profileKey,
        private readonly string $profileLabel,
        private readonly TableConfig $profileConfig,
    ) {}

    #[Override]
    public function key(): string
    {
        return $this->profileKey;
    }

    #[Override]
    public function label(): string
    {
        return $this->profileLabel;
    }

    #[Override]
    public function config(): TableConfig
    {
        return $this->profileConfig;
    }

    /** @return list<self> */
    public static function all(): array
    {
        $out = [];
        try {
            foreach (Sql::factory()->getArray('SELECT * FROM ' . self::TABLE . ' WHERE active = 1 ORDER BY prio, label') as $r) {
                $config = json_decode((string) $r['config'], true);
                try {
                    $out[] = new self((string) $r['key'], (string) $r['label'], TableConfig::fromArray(is_array($config) ? $config : []));
                } catch (Throwable) {
                    // invalid profile: skipped (the check page names it)
                }
            }
        } catch (Throwable) {
            // table not created yet
        }

        return $out;
    }

    /** @param array<string, mixed> $config see TableConfig::fromArray() */
    public static function store(string $key, string $label, array $config, bool $active = true): void
    {
        if (!preg_match('~^[a-z0-9][a-z0-9_:-]{0,63}$~', $key)) {
            throw new InvalidArgumentException(I18n::msg('routes_error_key', $key));
        }
        TableConfig::fromArray($config);   // validates names
        Sql::factory()->setQuery('INSERT INTO ' . self::TABLE . ' (`key`, label, config, active) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE label = VALUES(label), config = VALUES(config), active = VALUES(active)',
            [$key, $label, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $active ? 1 : 0]);
        Sources::reset();
        Routes::rebuildSource($key);
    }

    public static function drop(string $key): void
    {
        Sql::factory()->setQuery('DELETE FROM ' . self::TABLE . ' WHERE `key` = ?', [$key]);
        Sources::reset();
        Routes::rebuild(true);
    }
}
