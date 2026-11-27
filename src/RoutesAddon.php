<?php

namespace Klxm\Routes;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;

use function is_file;
use function preg_match;

/**
 * routes: clean addresses, websites and domains, SEO and GEO for REDAXO 6.
 *
 * Configuration in the project ({@see Router::$config}, {@see Seo\Head::$config}) and with classes ({@see AsSite},
 * {@see Attribute\AsRedirects}, {@see Attribute\AsRouteSource}, {@see Attribute\AsLinkScheme}); the backend pages are optional.
 */
final class RoutesAddon extends Addon
{
    /** File in the data folder: rebuild the addresses on the next request (written by migrations of other packages) */
    public const string REBUILD_FLAG = 'rebuild';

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
        // after an import or migration (e.g. from fluid): rebuild the addresses once, when all sources are known –
        // a migration requests it with the file {@see self::REBUILD_FLAG} in the data folder of routes
        if (is_file($flag = Path::addonData('routes', self::REBUILD_FLAG))) {
            Extension::register('PACKAGES_INCLUDED', static function () use ($flag): void {
                File::delete($flag);
                Sites::reset();
                Routes::rebuild(true);
            }, ExtensionLevel::Early);
        }
        // IndexNow: /{key}.txt
        Router::endpoint(static fn (string $p): bool => 1 === preg_match('~^/[a-zA-Z0-9-]{8,128}\.txt$~', $p), IndexNow::keyFile(...));
    }
}
