<?php

namespace Klxm\Routes;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Core;
use Redaxo\Core\Http\Request;
use Redaxo\Core\View\Asset;
use Yakamara\YRewrite\YRewrite;

use function str_starts_with;

/**
 * routes adds to yrewrite what is missing there: GEO (llms.txt, Markdown versions, AI crawlers), shortlinks, redirects
 * with wildcards and 410, 404 log, IndexNow, advice for editors and one login for all domains. Addresses, domains and SEO
 * fields belong to yrewrite.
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
    public function getPages(): iterable
    {
        // the pages are a section of the yrewrite page, see Backend\Pages
        return [];
    }

    #[Override]
    public function boot(): void
    {
        Perm::register();
        // URL scheme per domain; domains without settings keep the scheme set before
        if (!YRewrite::getScheme() instanceof RoutesScheme) {
            YRewrite::setScheme(new RoutesScheme(YRewrite::getScheme()));
        }
        Endpoints::boot();
        // link fields with the linkmap (Backend\LinkInput)
        if (Core::isBackend() && str_starts_with(Request::get('page', 'string', ''), Backend\Pages::key())) {
            Asset::addJsFile($this->getAssetsUrl('backend.js'));
        }
    }
}
