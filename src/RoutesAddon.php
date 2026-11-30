<?php

namespace Klxm\Routes;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Backend\MainPage;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Core;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Asset;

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

    /** The tables of the former rewriter (Schema::LEGACY) stay owned, so `migrate:cleanup` keeps them as long as routes is installed */
    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        return new OwnedSchema(tables: [...Schema::TABLES, ...Schema::LEGACY]);
    }

    #[Override]
    public function getPages(): iterable
    {
        $main = new MainPage('addons', 'routes', I18n::msg('routes_title'));
        $main->setIcon('rex-icon fa-solid fa-signs-post');
        $main->setRequiredPermissions(Perm::BASE);
        $main->addSubpage(new Page('advice', I18n::msg('routes_advice')));
        $domains = new Page('domains', I18n::msg('routes_domains'));
        $domains->setRequiredPermissions(Perm::SITES);
        $main->addSubpage($domains);
        $redirects = new Page('redirects', I18n::msg('routes_redirects'));
        $redirects->setRequiredPermissions(Perm::REDIRECTS);
        $main->addSubpage($redirects);
        $main->addSubpage(new Page('docs', I18n::msg('routes_docs')));

        yield $main;
    }

    #[Override]
    public function boot(): void
    {
        Perm::register();
        Endpoints::boot();
        // link fields with the linkmap (Backend\LinkInput)
        if (Core::isBackend() && str_starts_with(Request::get('page', 'string', ''), 'routes')) {
            Asset::addJsFile($this->getAssetsUrl('backend.js'));
        }
    }
}
