<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Klxm\Routes\TableSource;

/**
 * Records of a table as addresses below a page ({@see TableSource}).
 *
 * @see Slug, Title, Description, Image, Modified for the columns
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class FromTable
{
    /**
     * @param non-empty-string $table table, e.g. 'rex_news' (YForm tables too)
     * @param int $page page (article ID) below which the entries live and which displays them (more with {@see Mount})
     * @param string $where condition for visible entries (SQL, without visitor values), e.g. 'status = 1'
     * @param string|null $language column with the language ID; null = every entry in all languages
     * @param string $param parameter under which the page gets the ID of the entry (request and $_GET)
     * @param string $id column with the ID
     * @param string|null $pageColumn column with the page (article ID) per record – instead of $page
     * @param bool $sitemap records in the sitemap.xml and llms.txt
     */
    public function __construct(
        public string $table,
        public int $page = 0,
        public string $where = '',
        public ?string $language = null,
        public string $param = 'id',
        public string $id = 'id',
        public ?string $pageColumn = null,
        public bool $sitemap = true,
    ) {}
}
