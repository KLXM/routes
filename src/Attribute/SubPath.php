<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/**
 * Additional address below every record (repeatable) – the page gets the record's parameters plus these:
 *
 *     #[SubPath('ical', ['format' => 'ics'])]        /termine/sommerfest/ical
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class SubPath
{
    /** @param array<string, scalar> $params */
    public function __construct(
        public string $segment,
        public array $params = [],
    ) {}
}
