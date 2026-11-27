<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Seo\PageMeta;
use Klxm\Routes\Site;
use Redaxo\Core\Content\Article;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * The finished schema.org @graph of a page – add, change or remove nodes.
 *
 * @extends ExtensionPoint<list<array<string, mixed>>>
 */
final class StructuredGraph extends ExtensionPoint
{
    /** @param list<array<string, mixed>> $graph */
    public function __construct(
        array $graph,
        public readonly Article $article,
        public readonly PageMeta $meta,
        public readonly Site $site,
    ) {
        parent::__construct(self::class, $graph);
    }
}
