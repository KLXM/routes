<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\RobotsTxt;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;

use function implode;
use function preg_match;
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

    /** @var array<string, bool> */
    private static array $closed = [];

    /**
     * Is the website closed for search engines on this domain? Setting „gesperrt“, a variant (stage) domain – or rules
     * (own text, extension point) that disallow everything for all bots.
     */
    public static function locked(Site $site, ?Domain $domain): bool
    {
        if ($site->settings->locked || DomainRole::Variant === $domain?->role) {
            return true;
        }
        $key = $site->key . '|' . ($domain->host ?? '');

        return self::$closed[$key] ??= self::blocksAll(trim((string) Extension::dispatch(new RobotsTxt(self::DEFAULT . ('' !== $site->settings->robots ? "\n\n" . $site->settings->robots : ''), 'rules', $site, $domain))));
    }

    /** Do the rules disallow everything for all bots (`User-agent: *` … `Disallow: /`)? */
    public static function blocksAll(string $rules): bool
    {
        return 1 === preg_match('~^User-agent:\s*\*\s*\R(?:(?!User-agent).*\R)*?Disallow:\s*/\s*$~mi', $rules . "\n");
    }

    /** Rules for link previews (Facebook, LinkedIn …) when the website is otherwise locked */
    public static function previewRules(): string
    {
        return "# Linkvorschau beim Teilen (keine Suchmaschinen)\nUser-agent: " . implode("\nUser-agent: ", self::PREVIEW_BOTS)
            . "\nDisallow: " . Router::base() . "/redaxo/\nAllow: /";
    }

    public static function text(Site $site, ?Domain $domain): string
    {
        $base = Router::base();
        $closed = $site->settings->locked || DomainRole::Variant === $domain?->role;
        $rules = $closed ? "User-agent: *\nDisallow: /" : self::DEFAULT;
        if ('' !== $site->settings->robots) {
            $rules .= "\n\n" . $site->settings->robots;
        }
        $rules = trim((string) Extension::dispatch(new RobotsTxt($rules, 'rules', $site, $domain)));

        if ($closed || self::blocksAll($rules)) {
            if ($site->settings->previews && !self::mentionsPreviewBot($rules)) {
                $rules .= "\n\n" . self::previewRules();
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
