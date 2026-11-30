<?php

namespace Klxm\Routes;

use Klxm\Nav\ExtensionPoint\NavCategoryCheck;
use Klxm\Nav\ExtensionPoint\NavStart;
use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Backend\MainPage;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Asset;

use function class_exists;
use function in_array;
use function is_file;
use function preg_match;

/**
 * routes: clean addresses, websites and domains, SEO and GEO for REDAXO 6.
 *
 * Configuration in the project ({@see Router::$config}, {@see Seo\Head::$config}) and with classes ({@see AsRoutesSite},
 * {@see Attribute\AsRoutesRedirects}, {@see Attribute\AsRoutesSource}, {@see Attribute\AsRoutesLinkScheme}); the backend pages are optional.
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

    /** Backend: Addresses & SEO – check, websites, redirects, help (optional – everything works from code too) */
    #[Override]
    public function getPages(): iterable
    {
        $main = new MainPage('addons', 'routes', I18n::msg('routes_title'));
        $main->setIcon('rex-icon fa-solid fa-signs-post');
        $main->setRequiredPermissions(Perm::BASE);
        $main->addSubpage(new Page('check', I18n::msg('routes_check')));
        $sites = new Page('sites', I18n::msg('routes_sites'));
        $sites->setRequiredPermissions(Perm::SITES);
        $main->addSubpage($sites);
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
        // klxm/nav (optional): the navigation starts at the current website and leaves out the page trees of the others
        if (class_exists(NavStart::class)) {
            Extension::register(NavStart::class, static function (NavStart $ep): int|array {
                $site = Router::site();
                if ($site->isMain()) {
                    return $ep->subject;
                }

                // a single page (landing page) or a website without its category has no navigation
                return $site->single || null === Category::get($site->root) ? [] : $site->root;
            });
            Extension::register(NavCategoryCheck::class, static function (NavCategoryCheck $ep): bool {
                static $foreign = [];
                $site = Router::site();
                $foreign[$site->key] ??= Sites::foreignRoots($site);

                return $ep->subject && !in_array($ep->category->id, $foreign[$site->key], true);
            });
        }
        // IndexNow: /{key}.txt
        Router::endpoint(static fn (string $p): bool => 1 === preg_match('~^/[a-zA-Z0-9-]{8,128}\.txt$~', $p), IndexNow::keyFile(...));
        // link fields with the linkmap (Backend\LinkInput): SEO sidebar of pages and the pages of routes
        if (Core::isBackend() && 1 === preg_match('~^(content|routes)(/|$)~', Request::get('page', 'string', ''))) {
            Asset::addJsFile($this->getAssetsUrl('backend.js'));
        }
    }
}
