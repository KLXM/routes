<?php

namespace Klxm\Routes;

use Redaxo\Core\Security\Permission;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;

/**
 * Permissions of routes – admins have all of them.
 */
final class Perm
{
    /** See the check and the 404 log */
    public const string BASE = 'routes[]';
    /** Change the SEO settings of pages */
    public const string SEO = 'routes[seo]';
    /** Manage redirects and shortlinks */
    public const string REDIRECTS = 'routes[redirects]';
    /** Change websites, domains and their settings */
    public const string SITES = 'routes[sites]';

    public static function register(): void
    {
        Permission::register(self::BASE, I18n::msg('routes_perm_base'));
        Permission::register(self::SEO, I18n::msg('routes_perm_seo'), Permission::OPTIONS);
        Permission::register(self::REDIRECTS, I18n::msg('routes_perm_redirects'), Permission::OPTIONS);
        Permission::register(self::SITES, I18n::msg('routes_perm_sites'), Permission::OPTIONS);
    }

    public static function has(?User $user, string $perm): bool
    {
        return null !== $user && ($user->admin || $user->hasPerm($perm));
    }
}
