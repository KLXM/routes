<?php

namespace Klxm\Routes;

use Attribute;

/**
 * Registers a website as a PHP class – versioned with the project, read-only in interfaces:
 *
 *     #[AsRoutesSite('shop', 'Shop')]
 *     final class ShopSite extends SiteDefinition
 *     {
 *         public function config(): array
 *         {
 *             return [
 *                 'root' => 42,
 *                 'domains' => ['shop.example.de', 'shop.example.com' => ['language' => 2], 'shop.localhost' => ['role' => 'variant']],
 *                 'settings' => ['ai' => 'training'],
 *             ];
 *         }
 *     }
 *
 * Found by the core's ClassDiscovery (project, addons). A website from code replaces one from the database with the
 * same key – also the main website (`main`).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsRoutesSite
{
    public function __construct(
        /** Key: lowercase letters, digits, `-`, `_` */
        public string $key,
        public string $name = '',
    ) {}
}
