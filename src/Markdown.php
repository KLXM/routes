<?php

namespace Klxm\Routes;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleContent;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\ExtensionPoint\ResponseOutputFilter;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\BackendLogin;
use Throwable;

use function array_slice;
use function html_entity_decode;
use function implode;
use function in_array;
use function libxml_use_internal_errors;
use function mb_convert_encoding;
use function preg_match;
use function preg_replace;
use function rtrim;
use function str_contains;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function trim;

use const ENT_QUOTES;
use const LIBXML_NOERROR;

/**
 * Markdown version of the pages for AI assistants and agents (GEO): /seite.md or `Accept: text/markdown`, announced
 * in the page head as `<link rel="alternate" type="text/markdown">`. Made from the finished page: the content area
 * (`[data-routes-markdown]`, `<main>`, `[role=main]`, else `<body>` without header, navigation and footer).
 */
final class Markdown
{
    /** Elements that never belong to the text */
    private const array SKIP = ['script', 'style', 'noscript', 'template', 'svg', 'canvas', 'iframe', 'form', 'button', 'input', 'select', 'textarea', 'dialog', 'nav', 'video', 'audio', 'source'];

    /** Is the Markdown version requested? */
    public static function requested(): bool
    {
        if (Endpoints::$markdown) {
            return true;
        }
        if (!Core::hasRequest() || !Settings::of(Website::domain())->markdown) {
            return false;
        }
        $accept = (string) Core::getRequest()->headers->get('Accept', '');

        return str_contains($accept, 'text/markdown') && !str_contains($accept, 'text/html');
    }

    /** @internal Page → Markdown (only for visitors, not while editing) */
    #[AsExtension(ResponseOutputFilter::class, ExtensionLevel::Late)]
    public static function output(ExtensionPoint $ep): ?string
    {
        if (!Core::isFrontend() || !self::requested() || str_starts_with(Response::getStatus(), '404') || BackendLogin::hasSession()) {
            return null;
        }
        $article = Article::getCurrent();
        $md = self::fromHtml((string) $ep->subject);
        $title = $article->name ?? '';
        if ('' !== $title && !preg_match('~^# ~m', $md)) {
            $md = '# ' . $title . "\n\n" . $md;
        }
        $url = null !== $article ? Website::canonical($article->id, $article->languageId) : null;
        Response::sendContentType('text/markdown; charset=utf-8');
        Response::setHeader('X-Robots-Tag', 'noindex');
        Response::setHeader('Vary', 'Accept');
        if (null !== $url) {
            Response::setHeader('Link', '<' . $url . '>; rel="canonical"');
            $md .= "\n\n---\n\nSource: " . $url . "\n";
        }

        return $md;
    }

    /** Text of a page as Markdown – without rendering the template (llms-full.txt) */
    public static function ofArticle(int $articleId, int $languageId): string
    {
        try {
            $html = new ArticleContent($articleId, $languageId)->renderContent();
        } catch (Throwable) {
            return '';
        }

        return self::fromHtml('<main>' . $html . '</main>');
    }

    /** HTML → Markdown (content area of a page) */
    public static function fromHtml(string $html): string
    {
        if ('' === trim($html)) {
            return '';
        }
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . mb_convert_encoding($html, 'UTF-8', 'UTF-8'), LIBXML_NOERROR);
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);
        $root = $xp->query('//*[@data-routes-markdown]')->item(0) ?? $xp->query('//main')->item(0) ?? $xp->query('//*[@role="main"]')->item(0);
        if (null === $root) {
            $root = $xp->query('//body')->item(0);
            foreach (['//body/header', '//body/footer', '//*[@role="banner"]', '//*[@role="contentinfo"]'] as $q) {
                foreach ($xp->query($q) ?: [] as $n) {
                    $n->parentNode?->removeChild($n);
                }
            }
        }
        if (null === $root) {
            return '';
        }
        $md = self::children($root, 0);
        $md = (string) preg_replace("~\n{3,}~", "\n\n", $md);

        return trim($md) . "\n";
    }

    private static function children(DOMNode $node, int $depth): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= self::node($child, $depth);
        }

        return $out;
    }

    private static function node(DOMNode $n, int $depth): string
    {
        if ($n instanceof DOMText) {
            return (string) preg_replace('~\s+~u', ' ', $n->textContent);
        }
        if (!$n instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($n->tagName);
        if (in_array($tag, self::SKIP, true) || 'true' === $n->getAttribute('aria-hidden') || $n->hasAttribute('hidden')
            || $n->hasAttribute('data-routes-markdown-skip') || str_contains(' ' . $n->getAttribute('class') . ' ', ' sr-only ')) {
            return '';
        }
        $inline = static fn (): string => trim((string) preg_replace('~\s+~u', ' ', self::children($n, $depth)));

        return match ($tag) {
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => "\n\n" . str_repeat('#', (int) $tag[1]) . ' ' . $inline() . "\n\n",
            'p' => '' !== ($t = $inline()) ? "\n\n" . $t . "\n\n" : '',
            'br' => "  \n",
            'hr' => "\n\n---\n\n",
            'strong', 'b' => '' !== ($t = $inline()) ? '**' . $t . '**' : '',
            'em', 'i' => '' !== ($t = $inline()) ? '*' . $t . '*' : '',
            'code' => '`' . str_replace('`', '\`', $n->textContent) . '`',
            'pre' => "\n\n```\n" . rtrim($n->textContent) . "\n```\n\n",
            'a' => self::link($n, $inline()),
            'img' => '' !== ($alt = trim($n->getAttribute('alt'))) ? '![' . $alt . '](' . self::absolute($n->getAttribute('src')) . ')' : '',
            'blockquote' => "\n\n" . (string) preg_replace('~^~m', '> ', trim(self::children($n, $depth))) . "\n\n",
            'ul', 'ol' => self::list($n, $depth),
            'table' => self::table($n),
            'figcaption' => "\n" . $inline() . "\n",
            'dt' => "\n\n**" . $inline() . "**\n",
            'dd' => $inline() . "\n",
            'div', 'section', 'article', 'aside', 'figure', 'header', 'footer', 'main', 'details', 'summary', 'dl' => "\n" . self::children($n, $depth) . "\n",
            default => self::children($n, $depth),
        };
    }

    private static function link(DOMElement $a, string $text): string
    {
        $href = trim($a->getAttribute('href'));
        if ('' === $text) {
            return '';
        }
        if ('' === $href || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
            return $text;
        }

        return '[' . str_replace(['[', ']'], ['\[', '\]'], $text) . '](' . self::absolute($href) . ')';
    }

    private static function list(DOMElement $list, int $depth): string
    {
        $out = "\n";
        $i = 0;
        foreach ($list->childNodes as $li) {
            if (!$li instanceof DOMElement || 'li' !== strtolower($li->tagName)) {
                continue;
            }
            ++$i;
            $marker = 'ol' === strtolower($list->tagName) ? $i . '.' : '-';
            $text = trim((string) preg_replace("~\n{2,}~", "\n", self::children($li, $depth + 1)));
            $text = (string) preg_replace("~\n(?!\\s*(?:-|\\d+\\.) )~", "\n" . str_repeat('  ', $depth + 1), $text);
            $out .= str_repeat('  ', $depth) . $marker . ' ' . $text . "\n";
        }

        return 0 === $depth ? "\n" . $out . "\n" : $out;
    }

    private static function table(DOMElement $table): string
    {
        $rows = [];
        foreach (new DOMXPath($table->ownerDocument)->query('.//tr', $table) ?: [] as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $c) {
                if ($c instanceof DOMElement && in_array(strtolower($c->tagName), ['td', 'th'], true)) {
                    $cells[] = str_replace('|', '\|', trim((string) preg_replace('~\s+~u', ' ', $c->textContent)));
                }
            }
            if ([] !== $cells) {
                $rows[] = $cells;
            }
        }
        if ([] === $rows) {
            return '';
        }
        $cols = max(array_map('count', $rows));
        $line = static fn (array $cells): string => '| ' . implode(' | ', array_pad($cells, $cols, '')) . ' |';
        $out = "\n\n" . $line($rows[0]) . "\n" . '|' . str_repeat(' --- |', $cols) . "\n";
        foreach (array_slice($rows, 1) as $r) {
            $out .= $line($r) . "\n";
        }

        return $out . "\n";
    }

    private static function absolute(string $url): string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES);

        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? Website::absolute($url) : $url;
    }
}
