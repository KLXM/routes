<?php

namespace Klxm\Routes\Backend;

use Klxm\Routes\Perm;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Backend\ExtensionPoint\BackendPagesPrepared;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\Translation\I18n;

/**
 * The backend pages of routes are a section of the yrewrite page (YRewrite → Extras), not a main page of their own.
 *
 * @internal
 */
final class Pages
{
    public const string KEY = 'routes';

    /** Full key of a page of routes, e.g. `yrewrite/routes/domains` for `Url::backendPage()` */
    public static function key(string $page = ''): string
    {
        return 'yrewrite/' . self::KEY . ('' !== $page ? '/' . $page : '');
    }

    #[AsExtension(BackendPagesPrepared::class)]
    public static function attach(BackendPagesPrepared $ep): void
    {
        $yrewrite = $ep->subject['yrewrite'] ?? null;
        if (!$yrewrite instanceof Page) {
            return;
        }
        $addon = Addon::require('routes');
        $section = new Page(self::KEY, I18n::msg('routes_section'))
            ->setRequiredPermissions(Perm::BASE);
        foreach ([
            'advice' => [I18n::msg('routes_advice'), null],
            'domains' => [I18n::msg('routes_tab_domains'), Perm::SITES],
            'scheme' => [I18n::msg('routes_scheme'), Perm::SITES],
            'app' => [I18n::msg('routes_app'), Perm::SITES],
            'redirects' => [I18n::msg('routes_tab_rules'), Perm::REDIRECTS],
            'docs' => [I18n::msg('routes_docs'), null],
        ] as $key => [$title, $perm]) {
            $page = new Page($key, $title)->setSubPath($addon->getPath('pages/' . $key . '.php'));
            if (null !== $perm) {
                $page->setRequiredPermissions($perm);
            }
            $section->addSubpage($page);
        }
        $yrewrite->addSubpage($section);

        // yrewrite's page requires its forward permission; users with routes permissions only still reach this section
        $user = Core::getUser();
        if ($user && !$yrewrite->checkPermission($user) && $user->hasPerm(Perm::BASE)) {
            $yrewrite->setRequiredPermissions([]);
        }
    }
}
