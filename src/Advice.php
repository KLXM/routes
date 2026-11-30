<?php

namespace Klxm\Routes;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleContent;
use Redaxo\Core\Translation\I18n;
use Throwable;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\YRewrite;

use function str_starts_with;
use function str_replace;
use function array_values;
use function array_unique;
use function array_slice;
use function array_filter;
use function array_column;
use function count;
use function in_array;
use function libxml_use_internal_errors;
use function max;
use function mb_convert_encoding;
use function mb_strlen;
use function mb_strtolower;
use function min;
use function preg_match;
use function preg_split;
use function str_contains;
use function strip_tags;
use function time;
use function trim;
use function usort;

use const LIBXML_NOERROR;
use const PREG_SPLIT_NO_EMPTY;

/**
 * Hints for editors: what a page can do better for search engines and AI answers (SEO and GEO) – in plain language,
 * with a score. For interfaces like fluid (page settings, „SEO & KI“ overview) and the backend.
 *
 *     Advice::page($article)   ['score' => 0…100, 'hints' => [['level' => 'todo'|'tip'|'ok', 'topic' => …, 'text' => …]]]
 *     Advice::site()           pages with open points, the most urgent first
 */
final class Advice
{
    public const int TITLE_MAX = 65;
    public const int DESCRIPTION_MIN = 70;
    public const int DESCRIPTION_MAX = 160;

    /** Minimum of words for substance (AI answers quote pages that explain something) */
    public const int WORDS = 300;

    /** Content older than this (days) gets the hint to check it */
    public const int STALE_DAYS = 365;

    /** Link texts that say nothing about the target */
    private const array VAGUE_LINKS = ['hier', 'mehr', 'weiter', 'klicken', 'hier klicken', 'link', 'mehr erfahren', 'weiterlesen', 'details', 'click here', 'here', 'more', 'read more'];

    /** @var array<string, array{title: array<string, int>, description: array<string, int>}> website|language => text => pages */
    private static array $index = [];

    /** @return array{score: int, hints: list<array{level: 'todo'|'tip'|'ok', topic: string, text: string}>} */
    public static function page(Article $article, bool $content = true): array
    {
        $hints = [];
        $add = static function (string $level, string $topic, string $text) use (&$hints): void {
            $hints[] = ['level' => $level, 'topic' => $topic, 'text' => $text];
        };
        $domain = YRewrite::getDomainByArticleId($article->id, $article->languageId);
        $penalty = 0;

        if (!$article->isOnline()) {
            $add('tip', I18n::rawMsg('routes_topic_visibility'), I18n::rawMsg('routes_advice_offline'));
        }
        if (Website::noindex($article)) {
            $add('tip', I18n::rawMsg('routes_topic_visibility'), I18n::rawMsg('routes_advice_noindex'));
        }
        if (str_starts_with((string) $article->getValue('yrewrite_url_type'), 'REDIRECTION')) {
            $add('ok', I18n::rawMsg('routes_topic_visibility'), I18n::rawMsg('routes_advice_redirect'));

            return ['score' => 100, 'hints' => $hints];
        }

        // title
        $title = Website::title($article);
        $len = mb_strlen($title);
        if ($len > self::TITLE_MAX) {
            $add('todo', I18n::rawMsg('routes_topic_title'), I18n::rawMsg('routes_advice_title_long', $len, self::TITLE_MAX));
            $penalty += 10;
        } elseif ($len < 15 && $article->id !== $domain->getStartId()) {
            $add('tip', I18n::rawMsg('routes_topic_title'), I18n::rawMsg('routes_advice_title_short'));
            $penalty += 5;
        } else {
            $add('ok', I18n::rawMsg('routes_topic_title'), I18n::rawMsg('routes_advice_title_ok'));
        }
        if (self::duplicate($article, 'title', $title)) {
            $add('todo', I18n::rawMsg('routes_topic_title'), I18n::rawMsg('routes_advice_title_duplicate'));
            $penalty += 10;
        }

        // description
        $desc = trim(Website::description($article));
        if ('' === $desc) {
            $add('todo', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_advice_description_missing'));
            $penalty += 20;
        } elseif (mb_strlen($desc) < self::DESCRIPTION_MIN) {
            $add('tip', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_advice_description_short', mb_strlen($desc)));
            $penalty += 5;
        } elseif (mb_strlen($desc) > self::DESCRIPTION_MAX) {
            $add('tip', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_advice_description_long', mb_strlen($desc)));
            $penalty += 3;
        } else {
            $add('ok', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_advice_description_ok'));
        }
        if ('' !== $desc && self::duplicate($article, 'description', $desc)) {
            $add('todo', I18n::rawMsg('routes_topic_description'), I18n::rawMsg('routes_advice_description_duplicate'));
            $penalty += 8;
        }

        // image for sharing
        if ('' === trim((string) $article->getValue('yrewrite_image'))) {
            $add('tip', I18n::rawMsg('routes_topic_image'), I18n::rawMsg('routes_advice_image_missing'));
            $penalty += 5;
        }

        // content: substance, structure, images, links
        $html = $content ? self::html($article) : null;
        if (null !== $html) {
            [$words, $h1, $levels, $noAlt, $vague, $internal] = self::analyze($html);
            if ($words < self::WORDS) {
                $add('tip', I18n::rawMsg('routes_topic_content'), I18n::rawMsg('routes_advice_words_few', $words, self::WORDS));
                $penalty += $words < 80 ? 12 : 6;
            } else {
                $add('ok', I18n::rawMsg('routes_topic_content'), I18n::rawMsg('routes_advice_words_ok', $words));
            }
            if ($words > 400 && !in_array(2, $levels, true)) {
                $add('tip', I18n::rawMsg('routes_topic_structure'), I18n::rawMsg('routes_advice_subheadings'));
                $penalty += 6;
            }
            if ($h1 > 1) {
                $add('tip', I18n::rawMsg('routes_topic_structure'), I18n::rawMsg('routes_advice_h1', $h1));
                $penalty += 4;
            }
            if (self::skipsLevel($levels)) {
                $add('tip', I18n::rawMsg('routes_topic_structure'), I18n::rawMsg('routes_advice_heading_skip'));
                $penalty += 3;
            }
            if ($noAlt > 0) {
                $add('todo', I18n::rawMsg('routes_topic_images'), I18n::rawMsg('routes_advice_alt', $noAlt));
                $penalty += min(15, 5 * $noAlt);
            }
            if ($vague > 0) {
                $add('tip', I18n::rawMsg('routes_topic_links'), I18n::rawMsg('routes_advice_vague', $vague));
                $penalty += 3;
            }
            if (0 === $internal && $words > 150) {
                $add('tip', I18n::rawMsg('routes_topic_links'), I18n::rawMsg('routes_advice_internal'));
                $penalty += 3;
            }
        }

        // up to date
        if ($article->updateDate > 0 && $article->updateDate < time() - self::STALE_DAYS * 86400) {
            $add('tip', I18n::rawMsg('routes_topic_freshness'), I18n::rawMsg('routes_advice_stale'));
            $penalty += 5;
        }

        // GEO of the website (only if it matters for this page)
        if (AiCrawlers::All === Settings::of($domain)->crawlers()) {
            $add('tip', I18n::rawMsg('routes_topic_ai'), I18n::rawMsg('routes_advice_ai_blocked'));
        }

        $order = ['todo' => 0, 'tip' => 1, 'ok' => 2];
        usort($hints, static fn (array $a, array $b): int => $order[$a['level']] <=> $order[$b['level']]);

        return ['score' => max(0, 100 - $penalty), 'hints' => $hints];
    }

    /**
     * Pages of a website with open points – lowest score first.
     *
     * Without the analysis of the content (that renders every page) – it is part of Advice::page() of a single page.
     *
     * @param int|null $languageId only this language (null = all)
     * @return list<array{id: int, language: int, name: string, url: string, score: int, todo: int, tips: int, first: string, open: list<string>, tipTopics: list<string>}>
     */
    public static function site(?Domain $domain = null, ?int $languageId = null, int $limit = 1000): array
    {
        $out = [];
        foreach (array_slice(Website::pages($domain ?? Website::domain(), $languageId), 0, $limit) as $a) {
            $p = self::page($a, false);
            $of = static fn (string $level): array => array_values(array_filter($p['hints'], static fn (array $h): bool => $level === $h['level']));
            $open = [...$of('todo'), ...$of('tip')];
            if ([] !== $open) {
                $out[] = ['id' => $a->id, 'language' => $a->languageId, 'name' => $a->name, 'url' => str_replace('&amp;', '&', $a->getUrl()), 'score' => $p['score'],
                    'todo' => count($of('todo')), 'tips' => count($of('tip')), 'first' => $open[0]['topic'] . ': ' . $open[0]['text'],
                    'open' => array_values(array_unique(array_column($of('todo'), 'topic'))), 'tipTopics' => array_values(array_unique(array_column($of('tip'), 'topic')))];
            }
        }
        usort($out, static fn (array $a, array $b): int => [$a['score'], -$a['todo']] <=> [$b['score'], -$b['todo']]);

        return $out;
    }

    private static function html(Article $article): ?string
    {
        try {
            return new ArticleContent($article->id, $article->languageId)->renderContent();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Words, H1 count, heading levels, images without alt, vague link texts, internal links.
     *
     * @return array{0: int, 1: int, 2: list<int>, 3: int, 4: int, 5: int}
     */
    private static function analyze(string $html): array
    {
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . mb_convert_encoding($html, 'UTF-8', 'UTF-8') . '</body>', LIBXML_NOERROR);
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);
        foreach ($xp->query('//script|//style|//template|//noscript|//*[@aria-hidden="true"]') ?: [] as $n) {
            $n->parentNode?->removeChild($n);
        }
        $text = (string) $xp->query('//body')->item(0)?->textContent;
        $words = count(preg_split('~[^\p{L}\p{N}]+~u', strip_tags($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $levels = [];
        foreach ($xp->query('//h1|//h2|//h3|//h4|//h5|//h6') ?: [] as $h) {
            $levels[] = (int) substr($h->nodeName, 1);
        }
        $h1 = count(array_filter($levels, static fn (int $l): bool => 1 === $l));
        $noAlt = 0;
        foreach ($xp->query('//img') ?: [] as $img) {
            if ($img instanceof DOMElement && !$img->hasAttribute('alt') && 'presentation' !== $img->getAttribute('role')) {
                ++$noAlt;
            }
        }
        $vague = 0;
        $internal = 0;
        foreach ($xp->query('//a[@href]') ?: [] as $a) {
            if (!$a instanceof DOMElement) {
                continue;
            }
            $t = mb_strtolower(trim((string) preg_replace('~\s+~u', ' ', $a->textContent)));
            if (in_array(trim($t, ' .…»›→'), self::VAGUE_LINKS, true)) {
                ++$vague;
            }
            $href = $a->getAttribute('href');
            if (str_starts_with($href, '/') || str_starts_with($href, 'redaxo://') || (preg_match('~^https?://~i', $href) && '' !== Website::host() && str_contains($href, Website::host()))) {
                ++$internal;
            }
        }

        return [$words, $h1, $levels, $noAlt, $vague, $internal];
    }

    /** @param list<int> $levels */
    private static function skipsLevel(array $levels): bool
    {
        $prev = 0;
        foreach ($levels as $l) {
            if ($prev > 0 && $l > $prev + 1) {
                return true;
            }
            $prev = $l;
        }

        return false;
    }

    /** Does another online page of the same website and language have the same title/description? */
    private static function duplicate(Article $article, string $field, string $value): bool
    {
        $domain = YRewrite::getDomainByArticleId($article->id, $article->languageId);
        $key = $domain->getName() . '|' . $article->languageId;
        if (!isset(self::$index[$key])) {
            self::$index[$key] = ['title' => [], 'description' => []];
            foreach (Website::pages($domain, $article->languageId) as $other) {
                $t = mb_strtolower(trim(Website::title($other)));
                $d = mb_strtolower(trim(Website::description($other)));
                self::$index[$key]['title'][$t] = (self::$index[$key]['title'][$t] ?? 0) + 1;
                if ('' !== $d) {
                    self::$index[$key]['description'][$d] = (self::$index[$key]['description'][$d] ?? 0) + 1;
                }
            }
        }
        $want = mb_strtolower(trim($value));

        return '' !== $want && (self::$index[$key][$field][$want] ?? 0) > 1;
    }
}
