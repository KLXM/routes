<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Domain;
use Klxm\Routes\Site;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * All entries of the sitemap.xml of a website on a domain – add, change, remove.
 *
 * @extends ExtensionPoint<list<array{loc: string, lastmod: int|null, alternates: array<string, string>, images?: list<string>}>>
 */
final class SitemapEntries extends ExtensionPoint
{
    /** @param list<array{loc: string, lastmod: int|null, alternates: array<string, string>, images?: list<string>}> $entries */
    public function __construct(
        array $entries,
        public readonly Site $site,
        public readonly ?Domain $domain = null,
    ) {
        parent::__construct(self::class, $entries);
    }
}
