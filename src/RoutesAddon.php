<?php

namespace Klxm\Routes;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;

use function preg_match;

/**
 * routes: clean addresses, websites and domains, SEO and GEO for REDAXO 6.
 *
 * Configuration in the project ({@see Router::$config}, {@see Seo\Head::$config}) and with classes ({@see AsSite},
 * {@see Attribute\AsRedirects}, {@see Attribute\AsRouteSource}, {@see Attribute\AsLinkScheme}); the backend pages are optional.
 */
final class RoutesAddon extends Addon
{
    #[Override]
    public function install(): void
    {
        Schema::install();
    }

    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        return new OwnedSchema(tables: Schema::TABLES);
    }

    #[Override]
    public function boot(): void
    {
        Perm::register();
        Router::boot();
        // IndexNow: /{key}.txt
        Router::endpoint(static fn (string $p): bool => 1 === preg_match('~^/[a-zA-Z0-9-]{8,128}\.txt$~', $p), IndexNow::keyFile(...));
    }
}
