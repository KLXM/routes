<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\LlmsTxt;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;

use function array_slice;
use function count;
use function is_array;
use function mb_strimwidth;
use function preg_replace;
use function str_replace;
use function trim;
use function usort;

/**
 * llms.txt of a website (llmstxt.org) – an overview for AI assistants: name, description, the pages with their
 * description and the entries of the sources. llms-full.txt additionally contains the text of the pages.
 *
 * Only indexable addresses: no noindex, no foreign canonical, no redirects, not locked, not for blocked AI crawlers.
 * Sections can be changed with the extension point LlmsTxt.
 */
final class Llms
{
    /** Entries per source */
    public const int ENTRIES = 50;

    /** Pages in llms-full.txt (with text) */
    public const int FULL_PAGES = 100;

    /** Text of the file – null if switched off (404) */
    public static function text(Site $site, ?Domain $domain, bool $full = false): ?string
    {
        $s = $site->settings;
        if (!$s->llms || ($full && !$s->llmsFull) || Robots::locked($site, $domain) || AiCrawlers::All === $s->ai) {
            return null;
        }
        $lang = Sites::hostLanguage($site, $domain);
        $sections = Extension::dispatch(new LlmsTxt(self::sections($site, $domain, $lang, $full), $site, $full));
        $name = '' !== $site->name && !($site->isMain() && 'Website' === $site->name) ? $site->name : (string) ($s->organization['name'] ?? Core::getProject()->instanceName);
        $out = '# ' . self::line($name) . "\n\n";
        if ('' !== $s->description) {
            $out .= '> ' . self::line($s->description) . "\n\n";
        }
        foreach (is_array($sections) ? $sections : [] as $title => $items) {
            if ([] === $items) {
                continue;
            }
            $out .= '## ' . self::line((string) $title) . "\n\n";
            foreach ($items as $i) {
                $out .= '- [' . self::line($i['title']) . '](' . $i['url'] . ')' . ('' !== ($i['description'] ?? '') ? ': ' . self::line($i['description']) : '') . "\n";
            }
            $out .= "\n";
            if ($full) {
                foreach ($items as $i) {
                    if ('' !== trim($i['text'] ?? '')) {
                        $out .= '### ' . self::line($i['title']) . "\n\nSource: " . $i['url'] . "\n\n" . trim((string) preg_replace('~^(#{1,4}) ~m', '#$1 ', (string) $i['text'])) . "\n\n";
                    }
                }
            }
        }

        return trim($out) . "\n";
    }

    /** @return array<string, list<array{title: string, url: string, description?: string, text?: string}>> */
    private static function sections(Site $site, ?Domain $domain, int $lang, bool $full): array
    {
        $pages = [];
        Pages::preload();
        foreach (Routes::all() as $id => $byLang) {
            $r = $byLang[$lang] ?? null;
            if (null === $r || $r['site'] !== $site->key || $id === Article::getNotfoundArticleId() || $id === $site->notFound) {
                continue;
            }
            $a = Article::get($id, $lang);
            if (!$a || !$a->isOnlineIncludingParents() || Pages::hidden($id, $lang)) {
                continue;
            }
            $meta = Seo\Head::meta($a);
            $pages[] = [
                'title' => (string) ($meta->title ?? $a->name),
                'url' => Router::canonical($id, $lang),
                'description' => (string) ($meta->description ?? ''),
                'sort' => [count($a->path), $a->categoryId ? Category::get($a->categoryId)?->priority ?? 0 : 0, $a->priority],
                'id' => $id,
            ];
        }
        usort($pages, static fn (array $x, array $y): int => $x['sort'] <=> $y['sort']);
        $home = Router::home($site);
        $sections = [];
        $i = 0;
        foreach ($pages as $p) {
            $item = ['title' => $p['title'], 'url' => $p['url'], 'description' => $p['description']];
            if ($full && $i++ < self::FULL_PAGES) {
                $item['text'] = Markdown::ofArticle($p['id'], $lang);
            }
            $sections[$p['id'] === $home ? 'Home' : 'Pages'][] = $item;
        }

        $now = time();
        $bySource = [];
        foreach (Routes::entries() as $e) {
            if ($e->site !== $site->key || $e->languageId !== $lang || $e->noindex || !$e->sitemap || !$e->visibleAt($now)) {
                continue;
            }
            $bySource[$e->source][] = $e;
        }
        foreach ($bySource as $key => $entries) {
            $source = Sources::get($key);
            usort($entries, static fn (RouteEntry $a, RouteEntry $b): int => ($b->modified ?? 0) <=> ($a->modified ?? 0));
            foreach (array_slice($entries, 0, self::ENTRIES) as $e) {
                $meta = $source?->meta($e);
                $url = Router::canonicalFor($e->source, $e->id, $e->languageId);
                if ('' !== $url) {
                    $sections[$source?->label() ?? $key][] = ['title' => (string) ($meta->title ?? $e->slug), 'url' => $url, 'description' => (string) ($meta->description ?? '')];
                }
            }
        }

        return $sections;
    }

    private static function line(string $s): string
    {
        return mb_strimwidth(trim((string) preg_replace('~\s+~u', ' ', str_replace(["\r", "\n"], ' ', $s))), 0, 300, '…');
    }
}
