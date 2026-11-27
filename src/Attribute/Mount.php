<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/**
 * Page under which the records get their address and which shows them (repeatable): the same record at several places
 * of the website, each page with its own presentation. The first mount is canonical, the others point to it
 * (no duplicate content) – unless `canonical: true`.
 *
 *     #[Mount(12)]                                  /aktuelles/sommerfest
 *     #[Mount(40, segment: 'news')]                 /verein/news/sommerfest   (own segment between page and record)
 *     #[Mount(77, canonical: true)]                 on another website, canonical there
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class Mount
{
    public function __construct(
        public int $page,
        /** Path segment between the page and the record, e.g. 'news' */
        public string $segment = '',
        /** This address is canonical itself (e.g. on another website) */
        public bool $canonical = false,
    ) {}
}
