<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/**
 * Fixes the settings of a domain in code – at a class extending {@see \Klxm\Routes\DomainDefinition}. The backend then
 * only shows them. `*` applies to all domains without a class of their own.
 *
 *     #[AsRoutesDomain('www.example.org')]
 *     final class Main extends DomainDefinition
 *     {
 *         public function settings(DomainSettings $s): void
 *         {
 *             $s->ai = 'training';
 *             $s->llmsFull = true;
 *         }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsRoutesDomain
{
    public function __construct(public string $domain) {}
}
