<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\ArticleMeta;
use Klxm\Routes\Seo\PageMeta;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\MediaPool\Media;
use Throwable;

use function preg_match;

/**
 * SEO settings of the pages (table rex_routes_page, per page and language) – edited in the backend sidebar of a page or
 * in a frontend like fluid, all through this class.
 */
final class Pages
{
    public const string TABLE = 'rex_routes_page';

    /** @var array<string, PageSettings>|null article|language => settings of all pages (sitemap, llms.txt, check) */
    private static ?array $all = null;

    /** @var array<string, PageSettings> loaded one by one (normal page requests) */
    private static array $one = [];

    public static function get(int $articleId, int $languageId): PageSettings
    {
        $key = $articleId . '|' . $languageId;
        if (null !== self::$all) {
            return self::$all[$key] ?? new PageSettings();
        }
        if (!isset(self::$one[$key])) {
            try {
                $r = Sql::factory()->getArray('SELECT * FROM ' . self::TABLE . ' WHERE article_id = ? AND language_id = ?', [$articleId, $languageId])[0] ?? null;
            } catch (Throwable) {
                $r = null;
            }
            self::$one[$key] = null !== $r ? PageSettings::fromArray($r) : new PageSettings();
        }

        return self::$one[$key];
    }

    /** Load the settings of all pages at once (before going through many pages) */
    public static function preload(): void
    {
        self::all();
    }

    public static function save(int $articleId, int $languageId, PageSettings $s): void
    {
        $image = '' !== $s->image && Media::get($s->image) ? $s->image : '';
        Sql::factory()->setQuery(
            'INSERT INTO ' . self::TABLE . ' (article_id, language_id, title, description, image, noindex, nofollow, canonical, redirect, redirect_code, sitemap, type, updated)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description), image = VALUES(image), noindex = VALUES(noindex),
                nofollow = VALUES(nofollow), canonical = VALUES(canonical), redirect = VALUES(redirect), redirect_code = VALUES(redirect_code),
                sitemap = VALUES(sitemap), type = VALUES(type), updated = NOW()',
            [$articleId, $languageId, $s->title, $s->description, $image, $s->noindex ? 1 : 0, $s->nofollow ? 1 : 0, $s->canonical,
                $s->redirect, $s->redirectCode, $s->sitemap ? 1 : 0, $s->type],
        );
        self::reset();
        ArticleCache::delete($articleId, $languageId);
    }

    /** Is the page left out of sitemap, llms.txt and hreflang? (noindex, own canonical, redirect, „nicht in der Sitemap“) */
    public static function hidden(int $articleId, int $languageId): bool
    {
        $s = self::get($articleId, $languageId);

        return $s->noindex || !$s->sitemap || '' !== $s->redirect || ('' !== $s->canonical && !self::selfCanonical($articleId, $languageId, $s->canonical));
    }

    /** @return array{0: string, 1: int}|null address and code if the page is a redirect */
    public static function redirect(int $articleId, int $languageId): ?array
    {
        $s = self::get($articleId, $languageId);
        if ('' === $s->redirect) {
            return null;
        }
        $url = LinkSchemes::url($s->redirect, $languageId);

        return null !== $url && '' !== $url ? [$url, $s->redirectCode] : null;
    }

    /** Own canonical address (absolute) or null for the page itself */
    public static function canonical(int $articleId, int $languageId): ?string
    {
        $c = self::get($articleId, $languageId)->canonical;
        if ('' === $c) {
            return null;
        }
        $url = LinkSchemes::url($c, $languageId);

        return null !== $url && '' !== $url ? Router::absolute($url) : null;
    }

    private static function selfCanonical(int $articleId, int $languageId, string $canonical): bool
    {
        return 1 === preg_match('~^redaxo://' . $articleId . '(@' . $languageId . ')?$~', $canonical);
    }

    /**
     * @internal The page's settings into the meta data of the page head: title, description (else the website's),
     * image, robots, canonical
     */
    #[AsExtension]
    public static function articleMeta(ArticleMeta $ep): PageMeta
    {
        $m = $ep->subject;
        $a = $ep->article;
        $s = self::get($a->id, $a->languageId);
        if ('' !== $s->title) {
            $m->title = $m->documentTitle = $s->title;
        }
        if ('' !== $s->description) {
            $m->description = $s->description;
        }
        if ('' !== $s->image) {
            $m->image = $s->image;
        }
        if ($s->noindex) {
            $m->noindex = true;
        }
        if ($s->nofollow) {
            $m->nofollow = true;
        }
        if (null !== ($c = self::canonical($a->id, $a->languageId))) {
            $m->url = $c;
            $m->alternates = [];   // hreflang only on pages that are their own canonical
        }
        $m->pageType = $s->type;

        return $m;
    }

    /** @return array<string, PageSettings> */
    private static function all(): array
    {
        if (null !== self::$all) {
            return self::$all;
        }
        self::$all = [];
        try {
            foreach (Sql::factory()->getArray('SELECT * FROM ' . self::TABLE) as $r) {
                self::$all[$r['article_id'] . '|' . $r['language_id']] = PageSettings::fromArray($r);
            }
        } catch (Throwable) {
            // table not created yet
        }

        return self::$all;
    }

    public static function reset(): void
    {
        self::$all = null;
        self::$one = [];
    }
}
