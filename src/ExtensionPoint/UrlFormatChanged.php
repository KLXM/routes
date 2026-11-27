<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\UrlFormat;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * The ending of all addresses was changed in an interface (not dispatched for Router::$config in code).
 *
 * @extends ExtensionPoint<null>
 */
final class UrlFormatChanged extends ExtensionPoint
{
    public function __construct(
        public readonly UrlFormat $format,
    ) {
        parent::__construct(self::class, null, readonly: true);
    }
}
