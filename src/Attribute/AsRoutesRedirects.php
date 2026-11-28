<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Klxm\Routes\RedirectDefinition;

/**
 * Registers redirects as a PHP class ({@see RedirectDefinition}) – e.g. the address list of a relaunch,
 * versioned with the project. Read-only; rules in the database (interface) take precedence for the same source.
 *
 *     #[AsRoutesRedirects('relaunch-2026')]
 *     final class Relaunch extends RedirectDefinition
 *     {
 *         public function rules(): iterable
 *         {
 *             yield ['source' => '/alt/kontakt.html', 'target' => 'redaxo://12'];
 *             yield ['source' => '/blog/*', 'target' => '/aktuelles/*', 'code' => 308];
 *             yield ['source' => '/aktion', 'code' => 410];
 *         }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsRoutesRedirects
{
    public function __construct(
        public string $key,
        /** Website the rules apply to ('' = all), a rule may set its own `site` */
        public string $site = '',
    ) {}
}
