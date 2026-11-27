<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/**
 * Related table, usable in the address pattern and in conditions as `{alias.column}` (repeatable):
 *
 *     #[Join('category', table: 'rex_news_category', on: 'category_id')]
 *     #[Slug(pattern: '{category.name}/{title}')]     /aktuelles/sport/sommerfest
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class Join
{
    public function __construct(
        public string $alias,
        public string $table,
        /** column of the main table with the ID of the related record */
        public string $on,
        /** ID column of the related table */
        public string $id = 'id',
    ) {}
}
