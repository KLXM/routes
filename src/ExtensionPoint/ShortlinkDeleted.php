<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Shortlink;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/** @extends ExtensionPoint<null> */
final class ShortlinkDeleted extends ExtensionPoint
{
    public function __construct(
        public readonly Shortlink $shortlink,
    ) {
        parent::__construct(self::class, null, readonly: true);
    }
}
