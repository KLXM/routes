<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/**
 * Publishing date or period of the records – checked on every request, no rebuild needed: before „from“ the
 * address doesn't exist (404), after „until“ it is gone (404) and out of sitemap and llms.txt.
 *
 *     #[Published(from: 'publish_date')]
 *     #[Published(from: 'online_from', until: 'online_until')]
 *
 * Columns with a date, date and time or a Unix timestamp; empty = no limit.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Published
{
    public function __construct(
        public ?string $from = null,
        public ?string $until = null,
    ) {}
}
