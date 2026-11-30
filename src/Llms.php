<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\LlmsTxt;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\Seo;

use function count;
use function in_array;
use function is_array;
use function mb_strimwidth;
use function preg_replace;
use function str_replace;
use function trim;
use function usort;

/**
 * llms.txt of a website (llmstxt.org) – an overview for AI assistants: name, description, the pages with their
 * description; addons add records with the extension point. llms-full.txt additionally contains the text of the pages.
 *
 * Only indexable addresses: no noindex, no foreign canonical, no redirects, not locked, not for blocked AI crawlers.
 * Sections can be changed with the extension point LlmsTxt.
 */
final class Llms
{
    /** Pages in llms-full.txt (with text) */
    public const int FULL_PAGES = 100;

    /** Text of the file – null if switched off (404) */
    public static function text(Domain $domain, bool $full = false): ?string
    {
        $s = Settings::of($domain);
        if (!$s->llms || ($full && !$s->llmsFull) || Robots::locked($domain) || AiCrawlers::All === $s->crawlers()) {
            return null;
        }
        $lang = $domain->getStartClang();
        $sections = Extension::dispatch(new LlmsTxt(self::sections($domain, $lang, $full), $domain, $full));
        $start = Article::get($domain->getStartId(), $lang);
        $out = '# ' . self::line(null !== $start && !in_array($domain->getTitle(), ['', '%T', '%T / %SN'], true) ? new Seo($start->id, $lang)->getTitle() : Core::getProject()->instanceName) . "\n\n";
        $description = '' !== $s->description ? $s->description : (null !== $start ? Website::description($start) : '');
        if ('' !== $description) {
            $out .= '> ' . self::line($description) . "\n\n";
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
    private static function sections(Domain $domain, int $lang, bool $full): array
    {
        $pages = Website::pages($domain, $lang);
        $sort = static fn (Article $a): array => [count($a->path), $a->categoryId ? Category::get($a->categoryId)?->priority ?? 0 : 0, $a->priority];
        usort($pages, static fn (Article $x, Article $y): int => $sort($x) <=> $sort($y));
        $sections = [];
        foreach ($pages as $i => $a) {
            $item = ['title' => $a->name, 'url' => Website::canonical($a->id, $lang), 'description' => Website::description($a)];
            if ($full && $i < self::FULL_PAGES) {
                $item['text'] = Markdown::ofArticle($a->id, $lang);
            }
            $sections[$a->id === $domain->getStartId() ? 'Home' : 'Pages'][] = $item;
        }

        return $sections;
    }

    private static function line(string $s): string
    {
        return mb_strimwidth(trim((string) preg_replace('~\s+~u', ' ', str_replace(["\r", "\n"], ' ', $s))), 0, 300, '…');
    }
}
