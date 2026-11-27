<?php

namespace Klxm\Routes\Seo;

use Klxm\Meta\Alt;
use Klxm\Routes\ExtensionPoint\ArticleMeta;
use Klxm\Routes\ExtensionPoint\PageMetaResolved;
use Klxm\Routes\LinkSchemes;
use Klxm\Routes\Pages;
use Klxm\Routes\Robots;
use Klxm\Routes\Router;
use Klxm\Routes\Routes;
use Klxm\Routes\Site;
use Klxm\Routes\Sites;
use Klxm\Routes\SiteSettings;
use Klxm\Routes\Sources;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaPool\Media;

use function count;
use function date;
use function is_array;
use function json_encode;
use function preg_match;
use function str_replace;

use const DATE_ATOM;
use const JSON_HEX_TAG;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Page head for search engines and social networks – the same for pages and for entries of sources:
 * title, description, robots, canonical, hreflang (incl. x-default), Open Graph (og:url, og:type, og:locale, image with
 * dimensions), article:* times, twitter:card, custom tags and JSON-LD.
 *
 *     <title><?= escape(Head::title()) ?></title>
 *     <?= Head::render() ?>
 *
 * Where the data comes from (empty values never override): page (name, URL, languages) → extension point ArticleMeta
 * (e.g. SEO fields of the page) → entry of a source or resolver (RouteSource::meta) → Head::override() (blocks,
 * templates) → extension point PageMetaResolved. Custom tags: HeadConfig::$tags (every page), Head::add() (this request),
 * PageMeta::add() in an extension point. The same key replaces – so every value can be overridden.
 */
final class Head
{
    /** Project settings (Project::configure()); null = defaults */
    public static ?HeadConfig $config = null;

    /** @var array<string, HeadTag> custom tags of this request */
    private static array $tags = [];

    private static ?PageMeta $override = null;

    /** @var array<string, PageMeta> */
    private static array $resolved = [];

    public static function config(): HeadConfig
    {
        return self::$config ??= new HeadConfig();
    }

    /** Custom tags for this request (the same key replaces) */
    public static function add(HeadTag ...$tags): void
    {
        foreach ($tags as $t) {
            self::$tags[$t->key] = $t;
        }
        self::$resolved = [];
    }

    /**
     * Override data from an output – e.g. a block that shows an entry. Must happen before the page head
     * (templates render the content before the head). Arrays: title, description, image, canonical (or url), type ….
     *
     * @param PageMeta|array<string, mixed> $meta
     */
    public static function override(PageMeta|array $meta): void
    {
        if (is_array($meta)) {
            $m = new PageMeta();
            foreach ($meta as $k => $v) {
                $k = 'canonical' === $k ? 'url' : $k;
                if (property_exists($m, $k) && null !== $v && '' !== $v) {
                    $m->$k = $v;
                }
            }
            $meta = $m;
        }
        self::$override = (self::$override ?? new PageMeta())->merge($meta);
        self::$resolved = [];
    }

    /** Data of the current (or a given) page – including the entry of a source if the URL is one */
    public static function meta(?Article $article = null): PageMeta
    {
        $article ??= Article::getCurrent();
        if (null === $article) {
            return new PageMeta();
        }
        $key = $article->id . '|' . $article->languageId;
        if (isset(self::$resolved[$key])) {
            return self::$resolved[$key];
        }
        $match = Router::current();
        $match = null !== $match && $match->articleId === $article->id && $match->languageId === $article->languageId ? $match : null;

        $m = new PageMeta(
            title: $article->name,
            siteName: self::siteName(Sites::get(Routes::site($article->id, $article->languageId) ?? Site::MAIN) ?? Router::site()),
            url: '' !== ($c = Router::canonical($article->id, $article->languageId)) ? $c : null,
            locale: Language::get($article->languageId)->code ?? null,
            noindex: !$article->isOnline() || Robots::locked(Router::site(), Router::domain()) ? true : null,
            nofollow: !$article->isOnline() ? true : null,
            modified: $article->updateDate > 0 ? $article->updateDate : null,
        );
        $m->alternates = self::pageAlternates($article);
        $m = Extension::dispatch(new ArticleMeta($m, $article, $match));

        if (null !== $match) {
            if (null !== $match->url) {
                $m->url = Router::absolute($match->url);
                $m->alternates = [];
                foreach ($match->alternates as $lang => $url) {
                    if ('' !== $url && ($l = Language::get($lang)) && $l->isOnline()) {
                        $m->alternates[$l->code] = Router::absolute($url);
                    }
                }
                $m->alternates = self::withDefault($m->alternates);
            }
            if (null !== $match->entry && null !== ($own = Sources::get($match->entry->source)?->meta($match->entry))) {
                $m->merge($own);
            }
            if (null !== $match->entry && $match->entry->noindex) {
                $m->noindex = true;
            }
            if (null !== $match->entry && '' !== $match->entry->canonical && null !== ($c = LinkSchemes::url($match->entry->canonical, $match->languageId))) {
                $m->url = Router::absolute($c);
                $m->alternates = [];
            }
            if (null !== $match->meta) {
                $m->merge($match->meta);
            }
        }
        if (null !== self::$override) {
            if (null !== self::$override->url) {
                $m->alternates = [];   // own URL: the page's language versions no longer match
            }
            $m->merge(self::$override);
        }
        $m->tags = [...self::tagsOf(self::config()->tags), ...$m->tags, ...self::$tags];
        $m = Extension::dispatch(new PageMetaResolved($m, $article, $match));

        return self::$resolved[$key] = $m;
    }

    /**
     * Title in the browser tab and in search results: own title, else the website's template
     * ({@see SiteSettings::$title}: {title} {sep} {site} {parent} {lang} {domain}) – the suffix is dropped if
     * the title would get longer than titleMax. The start page shows the website's name.
     */
    public static function title(?Article $article = null): string
    {
        $article ??= Article::getCurrent();
        $m = self::meta($article);
        if (null !== $m->documentTitle && '' !== $m->documentTitle) {
            return $m->documentTitle;
        }
        $siteName = (string) $m->siteName;
        $site = null !== $article ? Sites::get(Routes::site($article->id, $article->languageId) ?? Site::MAIN) ?? Router::site() : Router::site();
        $isHome = null !== $article && $article->id === Router::home($site) && null === Router::current()?->entry && null === Router::current()?->url;
        $title = trim((string) $m->title);
        if ($isHome || '' === $title) {
            return '' !== $siteName ? $siteName : $title;
        }
        $s = $site->settings;
        $parents = null !== $article ? array_values(array_filter($article->path, static fn (int $c): bool => $c !== $article->id)) : [];
        $parent = [] !== $parents ? (Category::get($parents[count($parents) - 1], $article->languageId)->name ?? '') : '';
        $full = strtr($s->title, ['{title}' => $title, '{sep}' => $s->separator, '{site}' => $siteName, '{parent}' => $parent,
            '{lang}' => Language::get($article?->languageId ?? 0)->code ?? '', '{domain}' => Router::domain()->host ?? '']);
        $full = trim((string) preg_replace(['~\s+~u', '~(^\s*' . preg_quote($s->separator, '~') . '\s*|\s*' . preg_quote($s->separator, '~') . '\s*$)~u'], [' ', ''], $full));

        return mb_strlen($full) <= $s->titleMax || !str_contains($s->title, '{title}') ? $full : $title;
    }

    /** Name of a website for title and og:site_name: project setting, the website's name, organization, instance */
    public static function siteName(Site $site): string
    {
        if (null !== self::config()->siteName) {
            return self::config()->siteName;
        }
        if ('' !== $site->name && !($site->isMain() && 'Website' === $site->name)) {
            return $site->name;
        }

        return (string) ($site->settings->organization['name'] ?? Core::getProject()->instanceName);
    }

    /** All tags of the page head (without <title>) */
    public static function render(?Article $article = null): string
    {
        $m = self::meta($article);
        $t = [];
        $add = static function (HeadTag $tag) use (&$t): void {
            $t[$tag->key] = $tag;
        };
        if (null !== $m->description && '' !== $m->description) {
            $add(HeadTag::meta('description', $m->description));
        }
        $add(HeadTag::meta('robots', $m->noindex || $m->nofollow
            ? ($m->noindex ? 'noindex' : 'index') . ', ' . ($m->nofollow ? 'nofollow' : 'follow')
            : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'));
        if (null !== $m->url) {
            $add(HeadTag::link('canonical', $m->url));
        }
        if (count($m->alternates) > 1 && !$m->noindex) {
            foreach ($m->alternates as $code => $href) {
                $add(HeadTag::link('alternate', $href, ['hreflang' => $code]));
            }
        }
        $add(HeadTag::property('og:type', $m->type));
        if (null !== $m->url) {
            $add(HeadTag::property('og:url', $m->url));
        }
        $add(HeadTag::property('og:title', (string) ($m->title ?: $m->siteName)));
        if (null !== $m->description && '' !== $m->description) {
            $add(HeadTag::property('og:description', $m->description));
        }
        if (null !== $m->siteName && '' !== $m->siteName) {
            $add(HeadTag::property('og:site_name', $m->siteName));
        }
        if (null !== $m->locale) {
            $add(HeadTag::property('og:locale', self::ogLocale($m->locale)));
            foreach ($m->alternates as $code => $_) {
                if ('x-default' !== $code && $code !== $m->locale) {
                    $t['property:og:locale:alternate:' . $code] = HeadTag::property('og:locale:alternate', self::ogLocale($code));
                }
            }
        }
        $image = null !== $m->image && '' !== $m->image ? self::image($m) : null;
        if (null !== $image) {
            $add(HeadTag::property('og:image', $image['url']));
            foreach (['type', 'width', 'height', 'alt'] as $k) {
                if (null !== ($image[$k] ?? null) && '' !== $image[$k]) {
                    $add(HeadTag::property('og:image:' . $k, (string) $image[$k]));
                }
            }
        }
        if ('article' === $m->type) {
            if (null !== $m->published) {
                $add(HeadTag::property('article:published_time', date(DATE_ATOM, $m->published)));
            }
            if (null !== $m->modified) {
                $add(HeadTag::property('article:modified_time', date(DATE_ATOM, $m->modified)));
            }
        }
        if (null !== ($card = self::config()->twitterCard)) {
            $add(HeadTag::meta('twitter:card', null !== $image ? $card : 'summary'));
        }
        if (!$m->noindex && null !== $m->url && Router::site()->settings->markdown && null !== Router::current()) {
            $add(HeadTag::link('alternate', Router::markdownUrl($m->url), ['type' => 'text/markdown']));
        }
        foreach ($m->tags as $tag) {
            $t[$tag->key] = $tag;   // custom tags replace those of the routing
        }
        $h = '';
        foreach ($t as $tag) {
            $h .= '' !== ($out = $tag->render()) ? $out . "\n" : '';
        }
        $graph = self::config()->structuredData && null !== ($article ??= Article::getCurrent())
            ? StructuredData::graph($article, $m, Sites::get(Routes::site($article->id, $article->languageId) ?? Site::MAIN) ?? Router::site())
            : $m->jsonLd;
        if ([] !== $graph) {
            $h .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>' . "\n";
        }

        return $h;
    }

    /** Absolute URL of an image: media pool file or an already absolute URL ('' = doesn't exist) */
    public static function imageUrl(string $fileOrUrl): string
    {
        if ('' === $fileOrUrl || preg_match('~^https?://~i', $fileOrUrl)) {
            return $fileOrUrl;
        }
        $media = Media::get($fileOrUrl);

        return null !== $media ? Router::absolute(str_replace('./', '/', $media->getUrl())) : '';
    }

    /** @return array{url: string, type?: string|null, width?: int|null, height?: int|null, alt?: string|null}|null */
    private static function image(PageMeta $m): ?array
    {
        $url = self::imageUrl((string) $m->image);
        if ('' === $url) {
            return null;
        }
        $media = preg_match('~^https?://~i', (string) $m->image) ? null : Media::get((string) $m->image);

        return [
            'url' => $url,
            'type' => $m->imageType ?? $media?->type,
            'width' => $m->imageWidth ?? (null === $m->imageType ? $media?->width : null),
            'height' => $m->imageHeight ?? (null === $m->imageType ? $media?->height : null),
            'alt' => $m->imageAlt ?? (class_exists(Alt::class) ? Alt::of($media) ?: null : null),
        ];
    }

    /** hreflang of the page: languages in which it is online and indexable, its own canonical (incl. x-default) */
    private static function pageAlternates(Article $article): array
    {
        $out = [];
        foreach (Routes::all()[$article->id] ?? [] as $lang => $_) {
            $a = Article::get($article->id, $lang);
            $l = Language::get($lang);
            if ($a && $a->isOnline() && $l && $l->isOnline() && !Pages::hidden($article->id, $lang) && '' !== ($c = Router::canonical($article->id, $lang))) {
                $out[$l->code] = $c;
            }
        }

        return self::withDefault($out, Sites::get(Routes::site($article->id, $article->languageId) ?? Site::MAIN));
    }

    /** @param array<string, string> $alternates */
    private static function withDefault(array $alternates, ?Site $site = null): array
    {
        $start = Language::get(($site ?? Router::site())->defaultLanguage())?->code;
        if (count($alternates) > 1 && null !== $start && isset($alternates[$start])) {
            $alternates['x-default'] = $alternates[$start];
        }

        return $alternates;
    }

    /** „de“ → „de_DE“, „en“ → „en_US“ (Open Graph expects language_COUNTRY), „de-ch“ → „de_CH“ */
    private static function ogLocale(string $code): string
    {
        if (preg_match('~^([a-z]{2})[-_]([a-z]{2})$~i', $code, $m)) {
            return strtolower($m[1]) . '_' . strtoupper($m[2]);
        }
        $map = ['en' => 'en_US', 'da' => 'da_DK', 'cs' => 'cs_CZ', 'el' => 'el_GR', 'sv' => 'sv_SE', 'ja' => 'ja_JP', 'ko' => 'ko_KR', 'zh' => 'zh_CN', 'uk' => 'uk_UA', 'sl' => 'sl_SI', 'et' => 'et_EE', 'nb' => 'nb_NO'];

        return $map[strtolower($code)] ?? strtolower($code) . '_' . strtoupper($code);
    }

    /** @param list<HeadTag> $tags @return array<string, HeadTag> */
    private static function tagsOf(array $tags): array
    {
        $out = [];
        foreach ($tags as $t) {
            $out[$t->key] = $t;
        }

        return $out;
    }
}
