<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\RobotsTxt;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;

use function implode;
use function stripos;
use function trim;

/**
 * robots.txt of a website: base rules, own lines of the website, AI crawlers ({@see AiCrawlers}) and the sitemap line.
 *
 *  - Locked website (setting „gesperrt“) and variant domains (stage): `Disallow: /` for everyone; link previews may
 *    still read (PREVIEW_BOTS, setting) – they only read what someone shares.
 *  - Extension point RobotsTxt: part 'rules' replaces the rules, part 'text' changes the finished text.
 */
final class Robots
{
    public const string DEFAULT = "User-agent: *\nDisallow: /redaxo/\nDisallow: /*?rex_version=\nDisallow: /*?rex_history_date=";

    /** Link previews when sharing (image, title, text) – no search engines */
    public const array PREVIEW_BOTS = ['facebookexternalhit', 'Facebot', 'LinkedInBot', 'Twitterbot', 'Slackbot-LinkExpanding', 'Slackbot',
        'WhatsApp', 'TelegramBot', 'Discordbot', 'Mastodon', 'Pinterestbot', 'SkypeUriPreview', 'Applebot'];

    /** Is the website closed for search engines on this domain (setting or variant/stage domain)? */
    public static function locked(Site $site, ?Domain $domain): bool
    {
        return $site->settings->locked || DomainRole::Variant === $domain?->role;
    }

    public static function text(Site $site, ?Domain $domain): string
    {
        $base = Router::base();
        $rules = self::locked($site, $domain) ? "User-agent: *\nDisallow: /" : self::DEFAULT;
        if ('' !== $site->settings->robots) {
            $rules .= "\n\n" . $site->settings->robots;
        }
        $rules = trim((string) Extension::dispatch(new RobotsTxt($rules, 'rules', $site, $domain)));

        if (self::locked($site, $domain)) {
            if ($site->settings->previews && !self::mentionsPreviewBot($rules)) {
                $rules .= "\n\n# Linkvorschau beim Teilen (keine Suchmaschinen)\nUser-agent: " . implode("\nUser-agent: ", self::PREVIEW_BOTS)
                    . "\nDisallow: " . $base . "/redaxo/\nAllow: /";
            }
        } elseif ([] !== ($bots = $site->settings->ai->blocked())) {
            $rules .= "\n\n# " . (AiCrawlers::Training === $site->settings->ai ? 'KI-Training gesperrt, KI-Antworten erlaubt' : 'KI-Crawler gesperrt')
                . "\nUser-agent: " . implode("\nUser-agent: ", $bots) . "\nDisallow: /";
        }
        $origin = Core::hasRequest() ? Core::getRequest()->getSchemeAndHttpHost() . $base : '';
        $text = $rules . "\n\nSitemap: " . $origin . "/sitemap.xml\n";

        return (string) Extension::dispatch(new RobotsTxt($text, 'text', $site, $domain));
    }

    private static function mentionsPreviewBot(string $rules): bool
    {
        foreach (self::PREVIEW_BOTS as $bot) {
            if (false !== stripos($rules, $bot)) {
                return true;
            }
        }

        return false;
    }
}
