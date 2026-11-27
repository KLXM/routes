<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Domain;
use Klxm\Routes\Site;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * robots.txt of a website: first the rules ($part = 'rules' – replace, e.g. custom text), then the finished text
 * including the AI crawler rules and the sitemap line ($part = 'text' – extend).
 *
 * @extends ExtensionPoint<string>
 */
final class RobotsTxt extends ExtensionPoint
{
    /** @param 'rules'|'text' $part */
    public function __construct(
        string $text,
        public readonly string $part = 'text',
        public readonly ?Site $site = null,
        public readonly ?Domain $domain = null,
    ) {
        parent::__construct(self::class, $text);
    }
}
