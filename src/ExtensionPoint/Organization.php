<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Site;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * schema.org node of the organization (from the website settings) – replace or extend it, e.g. with opening hours,
 * address or geo coordinates of an addon. Keep `@id`, the other nodes refer to it.
 *
 * @extends ExtensionPoint<array<string, mixed>>
 */
final class Organization extends ExtensionPoint
{
    /** @param array<string, mixed> $node */
    public function __construct(
        array $node,
        public readonly Site $site,
    ) {
        parent::__construct(self::class, $node);
    }
}
