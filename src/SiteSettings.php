<?php

namespace Klxm\Routes;

use function array_filter;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function mb_substr;
use function preg_match;
use function trim;

/**
 * Settings of a website: title, robots.txt, AI crawlers, llms.txt, organization (schema.org) and IndexNow.
 */
final readonly class SiteSettings
{
    public const string TITLE = '{title} {sep} {site}';

    /**
     * @param string $title template of the title in the browser tab: {title} {sep} {site} {parent} {lang} {domain}
     * @param string $separator {sep}
     * @param int $titleMax the suffix after {title} is dropped if the title would get longer (search results cut at ~60)
     * @param string $robots additional lines of the robots.txt (User-agent, Allow, Disallow, Crawl-delay, Sitemap, comments)
     * @param bool $locked whole website blocked for search engines (stage, before launch): `Disallow: /`, noindex
     * @param bool $previews link previews (Facebook, LinkedIn …) may read even when the website is locked
     * @param bool $llms /llms.txt for AI assistants
     * @param bool $llmsFull /llms-full.txt with the text of the pages
     * @param bool $markdown Markdown version of every page (/seite.md, Accept: text/markdown)
     * @param string $description short description of the website (llms.txt, WebSite in schema.org)
     * @param array<string, mixed> $organization schema.org Organization: type, name, logo, url, sameAs, email, telephone, address
     * @param bool $indexNow report changed addresses to IndexNow (Bing, Yandex, Seznam, Naver …)
     * @param string $indexNowKey key of IndexNow (file /{key}.txt)
     * @param array<int, string> $prefixes language ID => own prefix instead of the language code (`/english` instead of `/en`)
     * @param bool $flat all pages on one level (/malabar instead of /kaffee/bohnen/indien/malabar) – names must be unique
     * @param int $skipCategories links to categories lead to their first subpage: 0 never, 1 if the start article has no content, 2 always
     */
    public function __construct(
        public string $title = self::TITLE,
        public string $separator = '–',
        public int $titleMax = 60,
        public string $robots = '',
        public AiCrawlers $ai = AiCrawlers::Allow,
        public bool $locked = false,
        public bool $previews = false,
        public bool $llms = true,
        public bool $llmsFull = false,
        public bool $markdown = true,
        public string $description = '',
        public array $organization = [],
        public bool $indexNow = false,
        public string $indexNowKey = '',
        public array $prefixes = [],
        public bool $flat = false,
        public int $skipCategories = 0,
    ) {}

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $d = new self();
        $str = static fn (string $k, string $default, int $max = 500): string => is_string($a[$k] ?? null) ? mb_substr(trim($a[$k]), 0, $max) : $default;
        $bool = static fn (string $k, bool $default): bool => isset($a[$k]) ? (bool) $a[$k] : $default;
        $prefixes = [];
        foreach (is_array($a['prefixes'] ?? null) ? $a['prefixes'] : [] as $lang => $p) {
            $p = trim((string) $p, '/ ');
            if ('' !== $p && preg_match('~^[a-z0-9][a-z0-9_-]{0,31}$~', $p)) {
                $prefixes[(int) $lang] = $p;
            }
        }
        $key = $str('indexNowKey', '', 128);

        return new self(
            title: $str('title', $d->title, 191) ?: $d->title,
            separator: $str('separator', $d->separator, 10),
            titleMax: (int) ($a['titleMax'] ?? $d->titleMax) ?: $d->titleMax,
            robots: self::robotsLines($str('robots', '', 4000)),
            ai: AiCrawlers::tryFrom((string) ($a['ai'] ?? '')) ?? $d->ai,
            locked: $bool('locked', $d->locked),
            previews: $bool('previews', $d->previews),
            llms: $bool('llms', $d->llms),
            llmsFull: $bool('llmsFull', $d->llmsFull),
            markdown: $bool('markdown', $d->markdown),
            description: $str('description', '', 1000),
            organization: self::organization(is_array($a['organization'] ?? null) ? $a['organization'] : []),
            indexNow: $bool('indexNow', $d->indexNow),
            indexNowKey: preg_match('~^[a-zA-Z0-9-]{8,128}$~', $key) ? $key : '',
            prefixes: $prefixes,
            flat: $bool('flat', $d->flat),
            skipCategories: in_array((int) ($a['skipCategories'] ?? 0), [0, 1, 2], true) ? (int) ($a['skipCategories'] ?? 0) : 0,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'title' => $this->title, 'separator' => $this->separator, 'titleMax' => $this->titleMax, 'robots' => $this->robots,
            'ai' => $this->ai->value, 'locked' => $this->locked, 'previews' => $this->previews, 'llms' => $this->llms,
            'llmsFull' => $this->llmsFull, 'markdown' => $this->markdown, 'description' => $this->description,
            'organization' => $this->organization, 'indexNow' => $this->indexNow, 'indexNowKey' => $this->indexNowKey,
            'prefixes' => $this->prefixes, 'flat' => $this->flat, 'skipCategories' => $this->skipCategories,
        ];
    }

    /** Only lines a robots.txt understands; control characters and repeated empty lines removed */
    public static function robotsLines(string $text): string
    {
        $out = [];
        foreach (preg_split('~\R~', $text) ?: [] as $line) {
            $line = trim((string) preg_replace('~[\x00-\x08\x0B-\x1F\x7F]~', '', $line));
            if ('' === $line) {
                if ([] !== $out && '' !== $out[array_key_last($out)]) {
                    $out[] = '';
                }
                continue;
            }
            if (str_starts_with($line, '#') || preg_match('~^(User-agent|Allow|Disallow|Crawl-delay|Sitemap|Content-Signal)\s*:~i', $line)) {
                $out[] = $line;
            }
        }

        return trim(implode("\n", $out));
    }

    /**
     * @param array<string, mixed> $o
     * @return array<string, mixed>
     */
    private static function organization(array $o): array
    {
        $out = [];
        $type = (string) ($o['type'] ?? '');
        $out['type'] = in_array($type, ['Organization', 'LocalBusiness', 'Corporation', 'NGO', 'EducationalOrganization', 'GovernmentOrganization', 'MedicalOrganization', 'Person'], true) ? $type : 'Organization';
        foreach (['name', 'logo', 'url', 'email', 'telephone', 'vatID', 'legalName'] as $k) {
            if (is_string($o[$k] ?? null) && '' !== trim($o[$k])) {
                $out[$k] = mb_substr(trim($o[$k]), 0, 300);
            }
        }
        $sameAs = is_array($o['sameAs'] ?? null) ? $o['sameAs'] : (preg_split('~\s+~', (string) ($o['sameAs'] ?? '')) ?: []);
        $sameAs = array_values(array_filter(array_map('trim', array_map('strval', $sameAs)), static fn (string $u): bool => 1 === preg_match('~^https://~', $u)));
        if ([] !== $sameAs) {
            $out['sameAs'] = $sameAs;
        }
        if (is_array($o['address'] ?? null)) {
            $address = [];
            foreach (['streetAddress', 'postalCode', 'addressLocality', 'addressRegion', 'addressCountry'] as $k) {
                if (is_string($o['address'][$k] ?? null) && '' !== trim($o['address'][$k])) {
                    $address[$k] = mb_substr(trim($o['address'][$k]), 0, 200);
                }
            }
            if ([] !== $address) {
                $out['address'] = $address;
            }
        }

        return $out;
    }
}
