<?php

namespace Klxm\Routes;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Translation\I18n;

use function count;
use function mb_strlen;
use function mb_strtolower;
use function parse_url;
use function strtolower;
use function trim;
use function usort;

use const PHP_URL_HOST;

/**
 * Check of addresses, SEO and GEO (console `routes:check`, backend page „Prüfung“, fluid): errors, warnings and hints.
 */
final class Check
{
    public const int TITLE_MAX = 60;
    public const int DESCRIPTION_MIN = 70;
    public const int DESCRIPTION_MAX = 160;

    /** @return list<array{level: 'error'|'warn'|'info', area: string, text: string, url: string}> */
    public static function run(): array
    {
        $out = [];
        $add = static function (string $level, string $area, string $text, string $url = '') use (&$out): void {
            $out[] = ['level' => $level, 'area' => $area, 'text' => $text, 'url' => $url];
        };
        $hosts = [];
        foreach (Sites::domains() as $d) {
            $hosts[$d->host] = true;
        }

        // websites and domains
        foreach (Sites::all() as $site) {
            $name = '' !== $site->name ? $site->name : $site->key;
            if ($site->settings->locked) {
                $add('warn', I18n::rawMsg('routes_topic_website'), I18n::rawMsg('routes_check_locked', $name));
            }
            if (AiCrawlers::All === $site->settings->ai) {
                $add('warn', I18n::rawMsg('routes_topic_geo'), I18n::rawMsg('routes_check_ai_all', $name));
            }
            if (!$site->isMain() && !Sites::isActive($site)) {
                $add('warn', I18n::rawMsg('routes_topic_website'), I18n::rawMsg('routes_check_no_domain', $name));
            }
            if (null !== $site->notFound && !Article::get($site->notFound)) {
                $add('error', I18n::rawMsg('routes_topic_website'), I18n::rawMsg('routes_check_notfound_missing', $name));
            }
            foreach (Sites::domainsOf($site) as $d) {
                if (DomainRole::Alias !== $d->role && !$d->https && !Sites::isLocal($d->host)) {
                    $add('warn', I18n::rawMsg('routes_topic_domain'), I18n::rawMsg('routes_check_no_https', $d->host));
                }
            }
            if ([] !== Sites::domainsOf($site) && null === Sites::primary($site, $site->defaultLanguage())) {
                $add('warn', I18n::rawMsg('routes_topic_domain'), I18n::rawMsg('routes_check_no_primary', $name));
            }
        }

        // real files in public/ hide the addresses of routes
        foreach (['robots.txt', 'sitemap.xml', 'llms.txt', 'llms-full.txt'] as $file) {
            if (is_file(Path::frontend($file))) {
                $add('error', I18n::rawMsg('routes_topic_webserver'), I18n::rawMsg('routes_check_real_file', $file));
            }
        }

        // pages: titles and descriptions
        Pages::preload();
        $titles = [];
        $descriptions = [];
        foreach (Routes::all() as $id => $byLang) {
            foreach ($byLang as $lang => $r) {
                $a = Article::get($id, $lang);
                if (!$a || !$a->isOnlineIncludingParents() || Pages::hidden($id, $lang) || $id === Article::getNotfoundArticleId()) {
                    continue;
                }
                $url = Router::canonical($id, $lang);
                $s = Pages::get($id, $lang);
                $title = Seo\Head::title($a);
                if (mb_strlen($title) > self::TITLE_MAX) {
                    $add('warn', I18n::rawMsg('routes_topic_title'), I18n::rawMsg('routes_check_title_long', $title, mb_strlen($title), self::TITLE_MAX), $url);
                }
                $titles[$r['site'] . '|' . $lang][mb_strtolower($title)][] = $url;
                $desc = trim($s->description);
                if ('' === $desc) {
                    $add('info', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_check_description_missing', $a->name), $url);
                } else {
                    if (mb_strlen($desc) < self::DESCRIPTION_MIN || mb_strlen($desc) > self::DESCRIPTION_MAX) {
                        $add('info', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_check_description_length', $a->name, mb_strlen($desc), self::DESCRIPTION_MIN, self::DESCRIPTION_MAX), $url);
                    }
                    $descriptions[$r['site'] . '|' . $lang][mb_strtolower($desc)][] = $url;
                }
                if ('' !== $s->canonical) {
                    $c = Pages::canonical($id, $lang);
                    $host = null !== $c ? strtolower((string) parse_url($c, PHP_URL_HOST)) : '';
                    if (null === $c) {
                        $add('error', I18n::rawMsg('routes_topic_canonical'), I18n::rawMsg('routes_check_canonical_dead', $a->name), $url);
                    } elseif ([] !== $hosts && !isset($hosts[$host])) {
                        $add('info', I18n::rawMsg('routes_topic_canonical'), I18n::rawMsg('routes_check_canonical_foreign', $a->name, $host), $url);
                    }
                }
                if ('' !== $s->redirect && null === Pages::redirect($id, $lang)) {
                    $add('error', I18n::rawMsg('routes_topic_redirect'), I18n::rawMsg('routes_check_page_redirect_dead', $a->name), $url);
                }
            }
        }
        foreach ([[$titles, 'title'], [$descriptions, 'description']] as [$groups, $kind]) {
            foreach ($groups as $byText) {
                foreach ($byText as $text => $urls) {
                    if (count($urls) > 1) {
                        $add('warn', I18n::rawMsg('routes_topic_' . $kind), I18n::rawMsg('routes_check_duplicate_' . $kind, count($urls), $text), $urls[0]);
                    }
                }
            }
        }

        // redirects: chains, loops, dead targets
        foreach (Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' WHERE active = 1 AND code <> 410') as $r) {
            $target = (string) $r['target'];
            if (null === LinkSchemes::url($target, Language::getStartId())) {
                $add('warn', I18n::rawMsg('routes_topic_redirect'), I18n::rawMsg('routes_check_redirect_dead', $r['source'], $target));
                continue;
            }
            if (str_starts_with($target, '/') && Redirects::exists($target, (string) $r['site'] ?: Site::MAIN)) {
                $add('warn', I18n::rawMsg('routes_topic_redirect'), I18n::rawMsg('routes_check_redirect_chain', $r['source'], $target));
            }
        }
        foreach (Sql::factory()->getArray('SELECT site, path, hits FROM ' . Redirects::TABLE_404 . ' WHERE hits >= 10 AND last_seen > NOW() - INTERVAL 30 DAY ORDER BY hits DESC LIMIT 20') as $r) {
            $add('info', I18n::rawMsg('routes_topic_404'), I18n::rawMsg('routes_check_404', $r['path'], $r['hits']));
        }

        // sources
        foreach (Sources::all() as $key => $source) {
            if ($source instanceof TableSource) {
                foreach ($source->problems() as $p) {
                    $add('error', I18n::rawMsg('routes_topic_source'), I18n::rawMsg('routes_check_source', $key, $p));
                }
            }
        }

        $order = ['error' => 0, 'warn' => 1, 'info' => 2];
        usort($out, static fn (array $a, array $b): int => $order[$a['level']] <=> $order[$b['level']]);

        return $out;
    }
}
