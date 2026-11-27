<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\Author;
use Klxm\Routes\Attribute\Canonical;
use Klxm\Routes\Attribute\Description;
use Klxm\Routes\Attribute\FromTable;
use Klxm\Routes\Attribute\Image;
use Klxm\Routes\Attribute\Join;
use Klxm\Routes\Attribute\MetaColumn;
use Klxm\Routes\Attribute\Modified;
use Klxm\Routes\Attribute\Mount;
use Klxm\Routes\Attribute\Noindex;
use Klxm\Routes\Attribute\Published;
use Klxm\Routes\Attribute\Slug;
use Klxm\Routes\Attribute\SubPath;
use Klxm\Routes\Attribute\Title;
use Klxm\Routes\Attribute\Where;
use LogicException;
use ReflectionClass;

use function array_map;
use function is_array;
use function preg_match;
use function sprintf;

/**
 * What a table source does – the same for classes with attributes ({@see TableSource}) and for profiles from the
 * interface ({@see ProfileSource}).
 */
final readonly class TableConfig
{
    /** Roles of the meta columns and their attribute classes */
    public const array ROLES = ['slug' => Slug::class, 'title' => Title::class, 'description' => Description::class, 'image' => Image::class,
        'modified' => Modified::class, 'noindex' => Noindex::class, 'canonical' => Canonical::class, 'author' => Author::class];

    /**
     * @param list<Mount> $mounts pages under which the records live; the first is canonical
     * @param list<Where> $conditions
     * @param array<string, MetaColumn> $columns role => column
     * @param list<Join> $joins
     * @param array<string, array<string, scalar>> $subPaths segment => parameters
     */
    public function __construct(
        public string $table,
        public array $mounts,
        public string $id = 'id',
        public string $param = 'id',
        public ?string $language = null,
        public string $where = '',
        public array $conditions = [],
        public ?Published $published = null,
        public ?string $pageColumn = null,
        public array $columns = [],
        public array $joins = [],
        public array $subPaths = [],
        public bool $sitemap = true,
    ) {
        foreach ([$table, $id, ...array_map(static fn (Join $j): string => $j->table, $joins)] as $name) {
            if (!preg_match('~^[a-zA-Z0-9_]+$~', $name)) {
                throw new LogicException(sprintf('Ungültiger Tabellen- oder Spaltenname „%s“.', $name));
            }
        }
    }

    /** From the attributes of a class */
    public static function fromClass(object|string $class): self
    {
        $ref = new ReflectionClass($class);
        $t = ($ref->getAttributes(FromTable::class)[0] ?? null)?->newInstance()
            ?? throw new LogicException(sprintf('%s braucht #[FromTable(…)].', $ref->getName()));
        $mounts = [];
        if ($t->page > 0) {
            $mounts[] = new Mount($t->page);
        }
        foreach ($ref->getAttributes(Mount::class) as $a) {
            $mounts[] = $a->newInstance();
        }
        $columns = [];
        foreach (self::ROLES as $role => $cls) {
            if (null !== ($a = $ref->getAttributes($cls)[0] ?? null)) {
                $columns[$role] = $a->newInstance();
            }
        }
        $subPaths = [];
        foreach ($ref->getAttributes(SubPath::class) as $a) {
            $sp = $a->newInstance();
            $subPaths[Routes::slugify($sp->segment)] = $sp->params;
        }

        return new self(
            table: $t->table,
            mounts: $mounts,
            id: $t->id,
            param: $t->param,
            language: $t->language,
            where: $t->where,
            conditions: array_map(static fn ($a) => $a->newInstance(), $ref->getAttributes(Where::class)),
            published: ($ref->getAttributes(Published::class)[0] ?? null)?->newInstance(),
            pageColumn: $t->pageColumn,
            columns: $columns,
            joins: array_map(static fn ($a) => $a->newInstance(), $ref->getAttributes(Join::class)),
            subPaths: $subPaths,
            sitemap: $t->sitemap,
        );
    }

    /**
     * From an array (profile of the interface, export):
     * table, id, param, language, page, pageColumn, mounts [{page, segment, canonical}], conditions [{column, operator, value}],
     * published {from, until}, columns {role: column | {column, withId, pattern}}, joins [{alias, table, on, id}],
     * subPaths {segment: {param: value}}, sitemap.
     *
     * @param array<string, mixed> $a
     */
    public static function fromArray(array $a): self
    {
        $mounts = [];
        if ((int) ($a['page'] ?? 0) > 0) {
            $mounts[] = new Mount((int) $a['page']);
        }
        foreach (is_array($a['mounts'] ?? null) ? $a['mounts'] : [] as $m) {
            if (is_array($m) && (int) ($m['page'] ?? 0) > 0) {
                $mounts[] = new Mount((int) $m['page'], (string) ($m['segment'] ?? ''), (bool) ($m['canonical'] ?? false));
            }
        }
        $columns = [];
        foreach (is_array($a['columns'] ?? null) ? $a['columns'] : [] as $role => $c) {
            $c = is_array($c) ? $c : ['column' => (string) $c];
            $col = (string) ($c['column'] ?? '');
            if (!isset(self::ROLES[$role]) || ('' === $col && '' === (string) ($c['pattern'] ?? ''))) {
                continue;
            }
            $columns[$role] = 'slug' === $role ? new Slug($col, (bool) ($c['withId'] ?? false), pattern: (string) ($c['pattern'] ?? '')) : new (self::ROLES[$role])($col);
        }
        $subPaths = [];
        foreach (is_array($a['subPaths'] ?? null) ? $a['subPaths'] : [] as $seg => $params) {
            $subPaths[Routes::slugify((string) $seg)] = is_array($params) ? $params : [];
        }
        $published = is_array($a['published'] ?? null) && ('' !== (string) ($a['published']['from'] ?? '') || '' !== (string) ($a['published']['until'] ?? ''))
            ? new Published(($a['published']['from'] ?? '') ?: null, ($a['published']['until'] ?? '') ?: null) : null;

        return new self(
            table: (string) ($a['table'] ?? ''),
            mounts: $mounts,
            id: (string) ($a['id'] ?? 'id') ?: 'id',
            param: (string) ($a['param'] ?? 'id') ?: 'id',
            language: ($a['language'] ?? '') ?: null,
            conditions: array_map(static fn (array $w): Where => Where::fromArray($w), array_filter(is_array($a['conditions'] ?? null) ? $a['conditions'] : [], 'is_array')),
            published: $published,
            pageColumn: ($a['pageColumn'] ?? '') ?: null,
            columns: $columns,
            joins: array_map(static fn (array $j): Join => new Join((string) $j['alias'], (string) $j['table'], (string) $j['on'], (string) ($j['id'] ?? 'id')),
                array_filter(is_array($a['joins'] ?? null) ? $a['joins'] : [], static fn ($j): bool => is_array($j) && isset($j['alias'], $j['table'], $j['on']))),
            subPaths: $subPaths,
            sitemap: (bool) ($a['sitemap'] ?? true),
        );
    }
}
