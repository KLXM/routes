<?php

namespace Klxm\Routes;

use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\YRewrite;

use function array_flip;
use function array_keys;
use function count;
use function date;
use function filter_var;
use function implode;
use function in_array;
use function json_encode;
use function preg_match;
use function preg_replace;
use function str_contains;
use function str_replace;
use function stripos;
use function substr;
use function substr_count;
use function time;
use function trim;

use const FILTER_VALIDATE_EMAIL;
use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;

/**
 * What search engines and AI answers read beyond yrewrite: large preview images in the robots tag, language versions in
 * the sitemap, content signals in robots.txt, speculation rules (pages open at once) and security.txt.
 */
final class ModernSeo
{
    public const string SPECULATION_PATH = '/speculationrules.json';
    public const string SECURITY_PATH = '/.well-known/security.txt';

    /** robots: large image previews and full snippets where the page may be indexed */
    public static function robots(string $tag, Domain $domain): string
    {
        if (!Settings::of($domain)->richPreviews || 1 !== preg_match('~content="([^"]*)"~', $tag, $m)) {
            return $tag;
        }
        $content = $m[1];
        if (false !== stripos($content, 'noindex') || false !== stripos($content, 'max-image-preview') || false !== stripos($content, 'none')) {
            return $tag;
        }

        return str_replace('content="' . $content . '"', 'content="' . $content . ', max-image-preview:large, max-snippet:-1, max-video-preview:-1"', $tag);
    }

    /** Header pointing to the speculation rules (no inline script, so no CSP nonce needed) */
    public static function speculationHeader(Domain $domain): void
    {
        if ('' !== Settings::of($domain)->speculation) {
            Response::setHeader('Speculation-Rules', '"' . Website::base() . self::SPECULATION_PATH . '"');
        }
    }

    /** @return array<string, mixed>|null */
    public static function speculationRules(Domain $domain): ?array
    {
        $mode = Settings::of($domain)->speculation;
        if (!in_array($mode, ['prefetch', 'prerender'], true)) {
            return null;
        }
        $base = Website::base();

        return [$mode => [[
            'source' => 'document',
            'where' => ['and' => [
                ['href_matches' => $base . '/*'],
                ['not' => ['href_matches' => [$base . '/redaxo/*', '*\\?*', '*.pdf', '*.zip', '*.md', '*logout*', '*abmelden*']]],
                ['not' => ['selector_matches' => '[rel~=nofollow], [download], [target=_blank], .no-prerender']],
            ]],
            'eagerness' => 'moderate',
        ]]];
    }

    /** Content signals (contentsignals.org) from the AI setting: may the texts be used for search, AI answers, AI training? */
    public static function contentSignals(string $rules, Domain $domain): string
    {
        $s = Settings::of($domain);
        if (!$s->contentSignals || Robots::blocksAll($rules) || false !== stripos($rules, 'Content-Signal:')) {
            return $rules;
        }
        $signal = 'Content-Signal: search=yes, ai-input=' . (AiCrawlers::All === $s->crawlers() ? 'no' : 'yes') . ', ai-train=' . (AiCrawlers::Allow === $s->crawlers() ? 'yes' : 'no');
        if (1 === preg_match('~^User-agent:\s*\*\s*$~mi', $rules)) {
            return (string) preg_replace('~^(User-agent:\s*\*\s*)$~mi', "$1\n" . $signal, $rules, 1);
        }

        return "User-agent: *\n" . $signal . "\nAllow: /\n\n" . $rules;
    }

    public static function securityTxt(Domain $domain): ?string
    {
        $contact = trim(Settings::of($domain)->securityContact);
        if ('' === $contact) {
            return null;
        }
        $contact = false !== filter_var($contact, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $contact : $contact;
        $languages = [];
        foreach ($domain->getClangs() as $id) {
            $code = Language::get($id)?->code;
            if (null !== $code) {
                $languages[] = substr($code, 0, 2);
            }
        }
        $languages = array_keys(array_flip([...$languages, 'en']));

        return 'Contact: ' . $contact . "\n"
            . 'Expires: ' . date('Y-m-d\TH:i:s\Z', time() + 330 * 86400) . "\n"
            . 'Preferred-Languages: ' . implode(', ', $languages) . "\n"
            . 'Canonical: ' . YRewrite::getFullPath(trim(self::SECURITY_PATH, '/')) . "\n";
    }

    /** @internal Endpoints::early() */
    public static function handle(string $path, Domain $domain): void
    {
        if (self::SPECULATION_PATH === $path && null !== ($rules = self::speculationRules($domain))) {
            Endpoints::respond((string) json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'application/speculationrules+json', ['Cache-Control: public, max-age=3600']);
        }
        if (self::SECURITY_PATH === $path && null !== ($text = self::securityTxt($domain))) {
            Endpoints::respond($text, 'text/plain; charset=utf-8', ['Cache-Control: public, max-age=86400']);
        }
    }

    /**
     * Sitemap: language versions of a page as `xhtml:link` (yrewrite lists them only in the page head).
     *
     * @internal
     */
    #[AsExtension('YREWRITE_DOMAIN_SITEMAP')]
    public static function sitemap(ExtensionPoint $ep): array
    {
        $entries = (array) $ep->subject;
        $domain = $ep->getParam('domain');
        if (!$domain instanceof Domain || !Settings::of($domain)->sitemapLanguages || count($domain->getClangs()) < 2) {
            return $entries;
        }
        $byUrl = [];
        $byArticle = [];
        foreach (YRewrite::getPathsByDomain($domain->getName()) as $id => $paths) {
            foreach ($paths as $clang => $path) {
                $url = YRewrite::getFullPath((string) $path);
                $byUrl[$url] = [(int) $id, (int) $clang];
                $byArticle[(int) $id][(int) $clang] = $url;
            }
        }
        $listed = [];
        foreach ($entries as $entry) {
            if (1 === preg_match('~<loc>([^<]+)</loc>~', (string) $entry, $m)) {
                $listed[$m[1]] = true;
            }
        }
        foreach ($entries as $i => $entry) {
            if (1 !== preg_match('~<loc>([^<]+)</loc>~', (string) $entry, $m) || !isset($byUrl[$m[1]]) || str_contains((string) $entry, 'xhtml:link')) {
                continue;
            }
            [$id] = $byUrl[$m[1]];
            $links = '';
            foreach ($byArticle[$id] as $clang => $url) {
                $code = Language::get($clang)?->code;
                if (null !== $code && isset($listed[$url])) {
                    $links .= "\n\t" . '<xhtml:link xmlns:xhtml="http://www.w3.org/1999/xhtml" rel="alternate" hreflang="' . \Redaxo\Core\View\escape($code) . '" href="' . \Redaxo\Core\View\escape($url) . '"/>';
                }
            }
            if (substr_count($links, '<xhtml:link') > 1) {
                $default = $byArticle[$id][$domain->getStartClang()] ?? null;
                if (null !== $default && isset($listed[$default])) {
                    $links .= "\n\t" . '<xhtml:link xmlns:xhtml="http://www.w3.org/1999/xhtml" rel="alternate" hreflang="x-default" href="' . \Redaxo\Core\View\escape($default) . '"/>';
                }
                $entries[$i] = str_replace("\n</url>", $links . "\n</url>", (string) $entry);
            }
        }

        return $entries;
    }
}
