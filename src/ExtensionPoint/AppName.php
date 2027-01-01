<?php

namespace Klxm\Routes\ExtensionPoint;

use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Yakamara\YRewrite\Domain;

/**
 * Name of the website for favicon title, web app manifest and offline page – e.g. the site name of a kit. `$set` tells
 * whether it was entered in routes (then better keep it).
 *
 * @extends ExtensionPoint<string>
 */
final class AppName extends ExtensionPoint
{
    public function __construct(
        string $name,
        public readonly Domain $domain,
        public readonly int $languageId,
        public readonly bool $set,
    ) {
        parent::__construct(self::class, $name);
    }
}
