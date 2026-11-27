<?php

namespace Klxm\Routes;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Language\Language;

use function count;
use function mb_strlen;
use function mb_strtolower;
use function parse_url;
use function sprintf;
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
                $add('warn', 'Website', sprintf('„%s“ ist für Suchmaschinen gesperrt (robots.txt Disallow: /, noindex).', $name));
            }
            if (AiCrawlers::All === $site->settings->ai) {
                $add('warn', 'GEO', sprintf('„%s“ sperrt alle KI-Crawler – die Website erscheint nicht in KI-Antworten.', $name));
            }
            if (!$site->isMain() && !Sites::isActive($site)) {
                $add('warn', 'Website', sprintf('„%s“ hat noch keine Domain – ihre Seiten gehören bis dahin zur Haupt-Website.', $name));
            }
            if (null !== $site->notFound && !Article::get($site->notFound)) {
                $add('error', 'Website', sprintf('Die 404-Seite von „%s“ gibt es nicht mehr.', $name));
            }
            foreach (Sites::domainsOf($site) as $d) {
                if (DomainRole::Alias !== $d->role && !$d->https && !Sites::isLocal($d->host)) {
                    $add('warn', 'Domain', sprintf('%s erzwingt kein https.', $d->host));
                }
            }
            if ([] !== Sites::domainsOf($site) && null === Sites::primary($site, $site->defaultLanguage())) {
                $add('warn', 'Domain', sprintf('„%s“ hat keine Hauptdomain für die Standardsprache.', $name));
            }
        }

        // real files in public/ hide the addresses of routes
        foreach (['robots.txt', 'sitemap.xml', 'llms.txt', 'llms-full.txt'] as $file) {
            if (is_file(Path::frontend($file))) {
                $add('error', 'Webserver', sprintf('public/%s ist eine echte Datei und überdeckt die Ausgabe von routes – bitte löschen.', $file));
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
                    $add('warn', 'Titel', sprintf('„%s“ ist %d Zeichen lang (Suchergebnisse zeigen etwa %d).', $title, mb_strlen($title), self::TITLE_MAX), $url);
                }
                $titles[$r['site'] . '|' . $lang][mb_strtolower($title)][] = $url;
                $desc = trim($s->description);
                if ('' === $desc) {
                    $add('info', 'Beschreibung', sprintf('„%s“ hat keine Beschreibung.', $a->name), $url);
                } else {
                    if (mb_strlen($desc) < self::DESCRIPTION_MIN || mb_strlen($desc) > self::DESCRIPTION_MAX) {
                        $add('info', 'Beschreibung', sprintf('„%s“: Beschreibung mit %d Zeichen (empfohlen %d–%d).', $a->name, mb_strlen($desc), self::DESCRIPTION_MIN, self::DESCRIPTION_MAX), $url);
                    }
                    $descriptions[$r['site'] . '|' . $lang][mb_strtolower($desc)][] = $url;
                }
                if ('' !== $s->canonical) {
                    $c = Pages::canonical($id, $lang);
                    $host = null !== $c ? strtolower((string) parse_url($c, PHP_URL_HOST)) : '';
                    if (null === $c) {
                        $add('error', 'Canonical', sprintf('„%s“: Die kanonische Adresse führt ins Leere.', $a->name), $url);
                    } elseif ([] !== $hosts && !isset($hosts[$host])) {
                        $add('info', 'Canonical', sprintf('„%s“ verweist auf eine fremde Domain (%s).', $a->name, $host), $url);
                    }
                }
                if ('' !== $s->redirect && null === Pages::redirect($id, $lang)) {
                    $add('error', 'Weiterleitung', sprintf('„%s“ leitet auf ein Ziel weiter, das es nicht gibt.', $a->name), $url);
                }
            }
        }
        foreach ([[$titles, 'Titel', 'Gleicher Titel'], [$descriptions, 'Beschreibung', 'Gleiche Beschreibung']] as [$groups, $area, $label]) {
            foreach ($groups as $byText) {
                foreach ($byText as $text => $urls) {
                    if (count($urls) > 1) {
                        $add('warn', $area, sprintf('%s auf %d Seiten: „%s“', $label, count($urls), $text), $urls[0]);
                    }
                }
            }
        }

        // redirects: chains, loops, dead targets
        foreach (Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' WHERE active = 1 AND code <> 410') as $r) {
            $target = (string) $r['target'];
            if (null === LinkSchemes::url($target, Language::getStartId())) {
                $add('warn', 'Weiterleitung', sprintf('%s → %s: Das Ziel gibt es nicht (mehr).', $r['source'], $target));
                continue;
            }
            if (str_starts_with($target, '/') && Redirects::exists($target, (string) $r['site'] ?: Site::MAIN)) {
                $add('warn', 'Weiterleitung', sprintf('%s → %s ist eine Kette – das Ziel leitet selbst weiter.', $r['source'], $target));
            }
        }
        foreach (Sql::factory()->getArray('SELECT site, path, hits FROM ' . Redirects::TABLE_404 . ' WHERE hits >= 10 AND last_seen > NOW() - INTERVAL 30 DAY ORDER BY hits DESC LIMIT 20') as $r) {
            $add('info', '404', sprintf('%s wurde %d-mal aufgerufen und nicht gefunden – eine Weiterleitung anlegen?', $r['path'], $r['hits']));
        }

        // sources
        foreach (Sources::all() as $key => $source) {
            if ($source instanceof TableSource) {
                foreach ($source->problems() as $p) {
                    $add('error', 'Quelle', sprintf('%s: %s', $key, $p));
                }
            }
        }

        $order = ['error' => 0, 'warn' => 1, 'info' => 2];
        usort($out, static fn (array $a, array $b): int => $order[$a['level']] <=> $order[$b['level']]);

        return $out;
    }
}
