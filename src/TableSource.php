<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\MetaColumn;
use Klxm\Routes\Attribute\Slug;
use Klxm\Routes\Attribute\Where;
use Klxm\Routes\Seo\PageMeta;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Language\Language;
use Throwable;

use function array_fill;
use function array_filter;
use function array_key_exists;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function date;
use function explode;
use function html_entity_decode;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function json_decode;
use function mb_strimwidth;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;
use function str_contains;
use function str_starts_with;
use function strip_tags;
use function strpos;
use function strtotime;
use function substr;
use function trim;

use const PREG_SET_ORDER;

/**
 * Records of a table as addresses – with attributes only, no code (or as a profile in the interface, {@see ProfileSource}):
 *
 *     #[AsRoutesSource('news', label: 'News')]
 *     #[FromTable('rex_news', page: 12, language: 'clang_id', param: 'news_id')]
 *     #[Where('status', 1)]                                   conditions (repeatable)
 *     #[Published(from: 'publish_date', until: 'publish_until')]   publishing date/period, checked on every request
 *     #[Join('category', table: 'rex_news_category', on: 'category_id')]
 *     #[Slug(pattern: '{category.name}/{title}')]             /aktuelles/sport/sommerfest
 *     #[Title('seo_title_{lang}')]                            per language: {lang} = language code
 *     #[Description('teaser')] #[Image('image')] #[Modified('updatedate')]
 *     #[Noindex('noindex')] #[Canonical('canonical_url')] #[Author('author')]
 *     #[Mount(40, segment: 'news')]                           further places (canonical: the first)
 *     #[SubPath('ical', ['format' => 'ics'])]                 /aktuelles/sommerfest/ical
 *     final class NewsRoutes extends TableSource {}
 *
 * The page gets the ID as a parameter (news_id) and outputs the entry. JSON fields with one value per language
 * (yform_lang_fields) work as columns too. For special cases override methods (rows(), slug(), meta() …).
 */
abstract class TableSource extends RouteSource
{
    private ?TableConfig $config = null;

    /** @var array<string, array<string, mixed>|null> */
    private array $rowCache = [];

    public function config(): TableConfig
    {
        return $this->config ??= TableConfig::fromClass($this);
    }

    /** @return array<string, MetaColumn> role (slug, title, description, image, modified, noindex, canonical, author) => column */
    public function columns(): array
    {
        return $this->config()->columns;
    }

    public function subPaths(): array
    {
        return $this->config()->subPaths;
    }

    public function entries(): iterable
    {
        $c = $this->config();
        foreach ($this->rows() as $row) {
            $id = (string) $row[$c->id];
            $langs = null !== $c->language ? array_filter([$this->languageOf($row)]) : Language::getAllIds();
            [$from, $until] = $this->window($row);
            foreach ($langs as $lang) {
                $slug = $this->slug($row, $lang);
                if ('' === $slug) {
                    continue;   // not translated
                }
                foreach ($c->mounts ?: [new Attribute\Mount(0)] as $n => $mount) {
                    $page = 0 === $n ? $this->page($row, $lang) : $mount->page;
                    if ($page < 1 || (null !== $c->pageColumn && $n > 0)) {
                        continue;
                    }
                    $own = $this->value($row, 'canonical', $lang);
                    yield new RouteEntry(
                        $this->key(), 0 === $n ? $id : $id . '~' . $n, $lang, $page,
                        ('' !== $mount->segment ? Routes::slugify($mount->segment, $lang) . '/' : '') . $slug,
                        params: [$c->param => $id],
                        modified: $this->modified($row),
                        sitemap: $c->sitemap && (0 === $n || $mount->canonical),
                        images: $this->images($row, $lang),
                        validFrom: $from,
                        validUntil: $until,
                        noindex: $this->flag($row, 'noindex'),
                        canonical: '' !== $own ? $own : (0 === $n || $mount->canonical ? '' : 'route://' . $this->key() . '/' . $id . '@' . $lang),
                    );
                }
            }
        }
    }

    public function exists(RouteEntry $entry): bool
    {
        return null !== $this->row($entry);
    }

    public function meta(RouteEntry $entry): ?PageMeta
    {
        $row = $this->row($entry);
        if (null === $row) {
            return null;
        }
        $lang = $entry->languageId;
        $text = fn (string $role): ?string => '' !== ($v = $this->value($row, $role, $lang)) ? $v : null;
        $desc = $text('description');
        $author = $text('author');
        [$published] = $this->window($row);

        return new PageMeta(
            title: $text('title') ?? (null !== ($s = $this->columns()['slug'] ?? null) && '' === ($s instanceof Slug ? $s->pattern : '') ? $text('slug') : null),
            description: null !== $desc ? mb_strimwidth(trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($desc)))), 0, 300, '…') : null,
            image: $this->images($row, $lang)[0] ?? null,
            type: 'article',
            published: $published,
            modified: $this->modified($row),
            author: null !== $author ? ['name' => $author] : null,
        );
    }

    public function editable(RouteEntry $entry): array
    {
        $row = $this->row($entry);
        if (null === $row) {
            return [];
        }
        $out = [];
        foreach ($this->columns() as $role => $col) {
            $name = $this->column($col->column, $entry->languageId);
            if ($col->editable && 'none' !== $col->kind() && '' !== $name && array_key_exists($name, $row) && !$this->isJson($row[$name])) {
                $out[] = new EditableField($role, $name, $col->label(), $col->kind(), (string) ($row[$name] ?? ''));
            }
        }

        return $out;
    }

    public function save(RouteEntry $entry, array $values): void
    {
        $set = [];
        foreach ($this->editable($entry) as $f) {
            if (array_key_exists($f->name, $values)) {
                $set[$f->name] = trim($values[$f->name]);
            }
        }
        if ($set) {
            Sql::factory()->setTable($this->config()->table)->setValues($set)->setWhere([$this->config()->id => $this->rowId($entry)])->update();
        }
        $this->rowCache = [];
        Routes::rebuildSource($this->key());
    }

    // ------------------------------------------------------------------ Query

    /**
     * Rows that get an address (conditions applied; publishing dates are checked later, on every request).
     *
     * @return list<array<string, mixed>>
     */
    protected function rows(): array
    {
        [$sql, $params] = $this->query();

        return Sql::factory()->getArray($sql, $params);
    }

    /**
     * SELECT with joins and conditions.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    protected function query(string $extraWhere = '', array $extraParams = [], ?int $languageId = null): array
    {
        $c = $this->config();
        $q = Sql::factory();
        $select = ['t.*'];
        $from = $q->escapeIdentifier($c->table) . ' t';
        $used = $this->joinColumns();
        foreach ($c->joins as $j) {
            $from .= ' LEFT JOIN ' . $q->escapeIdentifier($j->table) . ' ' . $q->escapeIdentifier($j->alias)
                . ' ON ' . $q->escapeIdentifier($j->alias) . '.' . $q->escapeIdentifier($j->id) . ' = t.' . $q->escapeIdentifier($j->on);
            foreach ($used[$j->alias] ?? [] as $col) {
                $select[] = $q->escapeIdentifier($j->alias) . '.' . $q->escapeIdentifier($col) . ' AS ' . $q->escapeIdentifier($j->alias . '.' . $col);
            }
        }
        $where = [];
        $params = [];
        foreach ($c->conditions as $w) {
            [$sqlPart, $p] = $this->condition($w, $languageId);
            $where[] = $sqlPart;
            $params = [...$params, ...$p];
        }
        if ('' !== $c->where) {
            $where[] = '(' . $c->where . ')';
        }
        if ('' !== $extraWhere) {
            $where[] = $extraWhere;
            $params = [...$params, ...$extraParams];
        }

        return ['SELECT ' . implode(', ', array_unique($select)) . ' FROM ' . $from . ([] !== $where ? ' WHERE ' . implode(' AND ', $where) : ''), $params];
    }

    /** @return array{0: string, 1: list<mixed>} */
    private function condition(Where $w, ?int $languageId): array
    {
        $q = Sql::factory();
        $col = str_contains($w->column, '.') ? implode('.', array_map($q->escapeIdentifier(...), explode('.', $w->column, 2))) : 't.' . $q->escapeIdentifier($this->column($w->column, $languageId ?? Language::getStartId()));
        $value = static fn (mixed $v): mixed => is_string($v) ? strtr($v, ['{now}' => date('Y-m-d H:i:s'), '{today}' => date('Y-m-d'),
            '{lang}' => (string) ($languageId ?? Language::getStartId()), '{lang_code}' => Language::get($languageId ?? Language::getStartId())->code ?? '']) : $v;

        return match ($w->operator) {
            'NULL' => [$col . ' IS NULL', []],
            'NOT NULL' => [$col . ' IS NOT NULL', []],
            'IN', 'NOT IN' => [$col . ' ' . $w->operator . ' (' . implode(',', array_fill(0, max(1, count((array) $w->value)), '?')) . ')',
                array_values(array_map($value, (array) $w->value ?: [null]))],
            default => [$col . ' ' . ('!=' === $w->operator ? '<>' : $w->operator) . ' ?', [$value($w->value)]],
        };
    }

    /** @return array<string, list<string>> alias => columns used in the address pattern and conditions */
    private function joinColumns(): array
    {
        $c = $this->config();
        $aliases = array_map(static fn ($j): string => $j->alias, $c->joins);
        $used = [];
        $slug = $c->columns['slug'] ?? null;
        $refs = $slug instanceof Slug && '' !== $slug->pattern ? $slug->pattern : '';
        foreach ($c->columns as $col) {
            $refs .= ' {' . $col->column . '}';
        }
        preg_match_all('~\{([a-zA-Z0-9_]+)\.([a-zA-Z0-9_{}]+)\}~', $refs, $m, PREG_SET_ORDER);
        foreach ($m as [, $alias, $col]) {
            if (in_array($alias, $aliases, true)) {
                $used[$alias][] = $col;
            }
        }

        return array_map(static fn (array $cols): array => array_values(array_unique($cols)), $used);
    }

    // ------------------------------------------------------------------ Values

    /** Page that shows the entry (override for special cases) */
    protected function page(array $row, int $languageId): int
    {
        return null !== $this->config()->pageColumn ? (int) ($row[$this->config()->pageColumn] ?? 0) : ($this->config()->mounts[0]->page ?? 0);
    }

    protected function slug(array $row, int $languageId): string
    {
        $slug = $this->columns()['slug'] ?? null;
        $id = (string) $row[$this->config()->id];
        if ($slug instanceof Slug && '' !== $slug->pattern) {
            $text = (string) preg_replace_callback('~\{([a-zA-Z0-9_.{}]+?)\}(?!\})~', fn (array $m): string => 'id' === $m[1] ? $id : $this->raw($row, $m[1], $languageId), $slug->pattern);
            $text = Routes::slugifyPath($text, $languageId);
        } else {
            $text = null !== $slug ? $this->value($row, 'slug', $languageId) : '';
            if ('' === $text) {
                return null === $slug ? $id : '';
            }
        }

        return $slug instanceof Slug && $slug->withId ? Routes::slugifyPath($text, $languageId) . '-' . $id : $text;
    }

    protected function modified(array $row): ?int
    {
        return $this->time($this->value($row, 'modified', Language::getStartId()));
    }

    /** @return list<string> */
    protected function images(array $row, int $languageId = 0): array
    {
        $v = $this->value($row, 'image', $languageId ?: Language::getStartId());

        return array_values(array_filter(array_map('trim', explode(',', $v))));
    }

    /** Value of a role's column in a language (language placeholders, JSON fields per language) */
    protected function value(array $row, string $role, int $languageId): string
    {
        $col = $this->columns()[$role] ?? null;

        return null !== $col && '' !== $col->column ? $this->raw($row, $col->column, $languageId) : '';
    }

    private function raw(array $row, string $column, int $languageId): string
    {
        $v = $row[$this->column($column, $languageId)] ?? '';
        if ($this->isJson($v)) {
            $d = json_decode((string) $v, true);
            $code = Language::get($languageId)->code ?? '';
            $v = is_array($d) ? ($d[(string) $languageId] ?? $d[$code] ?? $d[(string) Language::getStartId()] ?? '') : $v;
            $v = is_array($v) ? (string) ($v['value'] ?? '') : $v;
        }

        return trim((string) $v);
    }

    /** Column name with {lang} (language code) and {clang} (language ID) replaced */
    protected function column(string $column, int $languageId): string
    {
        return strtr($column, ['{lang}' => Language::get($languageId)->code ?? (string) $languageId, '{clang}' => (string) $languageId]);
    }

    private function isJson(mixed $v): bool
    {
        return is_string($v) && str_starts_with(trim($v), '{') && is_array(json_decode($v, true));
    }

    private function flag(array $row, string $role): bool
    {
        $v = $this->value($row, $role, Language::getStartId());

        return '' !== $v && '0' !== $v;
    }

    /** @return array{0: int|null, 1: int|null} published from, until */
    private function window(array $row): array
    {
        $p = $this->config()->published;
        if (null === $p) {
            return [null, null];
        }

        return [null !== $p->from ? $this->time((string) ($row[$p->from] ?? '')) : null, null !== $p->until ? $this->time((string) ($row[$p->until] ?? '')) : null];
    }

    private function time(string $v): ?int
    {
        $v = trim($v);
        if ('' === $v || str_starts_with($v, '0000-00-00')) {
            return null;
        }

        return is_numeric($v) ? ((int) $v ?: null) : (strtotime($v) ?: null);
    }

    /** Language of a record from the language column: ID or code („de“) */
    protected function languageOf(array $row): ?int
    {
        $v = trim((string) ($row[(string) $this->config()->language] ?? ''));
        if (is_numeric($v)) {
            return Language::exists((int) $v) ? (int) $v : null;
        }
        foreach (Language::getAll() as $l) {
            if ('' !== $v && $l->code === $v) {
                return $l->id;
            }
        }

        return null;
    }

    /** ID of the record (without the mount suffix ~n) */
    protected function rowId(RouteEntry $entry): string
    {
        $pos = strpos($entry->id, '~');

        return false === $pos ? $entry->id : substr($entry->id, 0, $pos);
    }

    /** Row of an entry if it still matches the conditions */
    protected function row(RouteEntry $entry): ?array
    {
        $id = $this->rowId($entry);
        $key = $id . '|' . $entry->languageId;
        if (!array_key_exists($key, $this->rowCache)) {
            $c = $this->config();
            $q = Sql::factory();
            [$sql, $params] = $this->query('t.' . $q->escapeIdentifier($c->id) . ' = ?', [$id], $entry->languageId);
            $row = Sql::factory()->getArray($sql . ' LIMIT 1', $params)[0] ?? null;
            $this->rowCache[$key] = null !== $row && (null === $c->language || $this->languageOf($row) === $entry->languageId) ? $row : null;
        }

        return $this->rowCache[$key];
    }

    /**
     * @internal for the check page: does the configuration work (table and columns exist)?
     *
     * @return list<string>
     */
    public function problems(): array
    {
        try {
            [$sql, $params] = $this->query();
            Sql::factory()->getArray($sql . ' LIMIT 1', $params);
        } catch (Throwable $e) {
            return [$e->getMessage()];
        }

        return [] === $this->config()->mounts && null === $this->config()->pageColumn ? ['Keine Seite angegeben (page, Mount oder pageColumn).'] : [];
    }
}
