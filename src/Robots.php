<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\RobotsTxt;
use Redaxo\Core\ExtensionPoint\Extension;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\Seo;
use Yakamara\YRewrite\YRewrite;

use function header;
use function implode;
use function preg_match;
use function stripos;
use function trim;

/** robots.txt: the rules of yrewrite's domain plus AI crawlers, link previews and the sitemap line */
final class Robots
{
    /** Link previews when sharing (image, title, text) – no search engines */
    public const array PREVIEW_BOTS = ['facebookexternalhit', 'Facebot', 'LinkedInBot', 'Twitterbot', 'Slackbot-LinkExpanding', 'Slackbot',
        'WhatsApp', 'TelegramBot', 'Discordbot', 'Mastodon', 'Pinterestbot', 'SkypeUriPreview', 'Applebot'];

    /** Do the domain's rules disallow everything for all bots? */
    public static function locked(Domain $domain): bool
    {
        return self::blocksAll(self::rules($domain));
    }

    public static function blocksAll(string $rules): bool
    {
        return 1 === preg_match('~^User-agent:\s*\*\s*\R(?:(?!User-agent).*\R)*?Disallow:\s*/\s*$~mi', $rules . "\n");
    }

    public static function text(Domain $domain): string
    {
        $s = Settings::of($domain);
        $rules = self::rules($domain);
        if (self::blocksAll($rules)) {
            if ($s->previews && false === stripos($rules, 'facebookexternalhit')) {
                $rules .= "\n\n# Link previews when sharing (no search engines)\nUser-agent: " . implode("\nUser-agent: ", self::PREVIEW_BOTS) . "\nAllow: /";
            }
        } elseif ([] !== ($bots = $s->crawlers()->blocked())) {
            $rules .= "\n\n# " . (AiCrawlers::Training === $s->crawlers() ? 'AI training blocked, AI answers allowed' : 'AI crawlers blocked')
                . "\nUser-agent: " . implode("\nUser-agent: ", $bots) . "\nDisallow: /";
        }

        $rules = ModernSeo::contentSignals($rules, $domain);

        return (string) Extension::dispatch(new RobotsTxt($rules . "\n\nSitemap: " . YRewrite::getFullPath('sitemap.xml') . "\n", $domain));
    }

    /** @internal */
    public static function send(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-cache');
        echo self::text(Website::domain());
        exit;
    }

    private static function rules(Domain $domain): string
    {
        return trim('' !== trim($domain->getRobots()) ? $domain->getRobots() : Seo::$robotsDefault);
    }
}
