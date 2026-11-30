<?php

namespace Klxm\Routes\ExtensionPoint;

use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Yakamara\YRewrite\Domain;

/**
 * Finished robots.txt of a domain (rules, AI crawlers, sitemap line).
 *
 * @extends ExtensionPoint<string>
 */
final class RobotsTxt extends ExtensionPoint
{
    public function __construct(string $text, public readonly Domain $domain)
    {
        parent::__construct(self::class, $text);
    }
}
