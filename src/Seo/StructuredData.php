<?php

namespace Klxm\Routes\Seo;

use Klxm\Routes\ExtensionPoint\Organization;
use Klxm\Routes\ExtensionPoint\StructuredGraph;
use Klxm\Routes\Router;
use Klxm\Routes\Routes;
use Klxm\Routes\Site;
use Klxm\Routes\Sites;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Language\Language;

use function array_filter;
use function count;
use function date;
use function in_array;
use function is_array;
use function str_starts_with;

/**
 * schema.org as one linked @graph per page – the basis every page gets, more nodes come from PageMeta::$jsonLd
 * (sources, blocks, addons):
 *
 *  - Organization (or LocalBusiness, Person … from the website settings): complete on the start page, else a reference
 *  - WebSite with publisher and language
 *  - WebPage (or the page type: AboutPage, ContactPage, FAQPage …) with dateModified, datePublished, inLanguage,
 *    primaryImageOfPage, breadcrumb
 *  - BreadcrumbList: start page › parent pages › page (› entry)
 *  - on an entry with type „article“: Article with author, dates and image
 *
 * Nodes of PageMeta::$jsonLd with a relative @id („#faq1“) get the page address in front.
 */
final class StructuredData
{
    /** @return list<array<string, mixed>> */
    public static function graph(Article $article, PageMeta $m, Site $site): array
    {
        $lang = Language::get($article->languageId)->code ?? 'de';
        $homeId = Router::home($site);
        $home = Router::canonical($homeId, $article->languageId) ?: Router::absolute('/');
        $url = $m->url ?? Router::canonical($article->id, $article->languageId);
        $isHome = $article->id === $homeId && null === Router::current()?->entry;
        $orgId = $home . '#organization';
        $org = Extension::dispatch(new Organization(self::organization($site, $m, $home, $orgId), $site));
        $org['@id'] = $orgId;

        $graph = [];
        $graph[] = $isHome ? $org : ['@type' => $org['@type'], '@id' => $orgId, 'name' => $org['name'], 'url' => $org['url']];
        $graph[] = array_filter(['@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => $m->siteName,
            'description' => '' !== $site->settings->description ? $site->settings->description : null, 'inLanguage' => $lang, 'publisher' => ['@id' => $orgId]]);

        $crumbs = self::breadcrumbs($article, $m, $url, $home, $homeId);
        $image = null !== $m->image && '' !== $m->image ? Head::imageUrl($m->image) : '';
        $graph[] = array_filter([
            '@type' => $m->pageType ?? 'WebPage', '@id' => $url . '#webpage', 'url' => $url, 'name' => $m->documentTitle ?? $m->title,
            'description' => $m->description, 'inLanguage' => $lang, 'isPartOf' => ['@id' => $home . '#website'],
            'about' => $isHome ? ['@id' => $orgId] : null,
            'primaryImageOfPage' => '' !== $image ? ['@type' => 'ImageObject', 'url' => $image] : null,
            'breadcrumb' => count($crumbs) > 1 ? ['@id' => $url . '#breadcrumb'] : null,
            'datePublished' => null !== $m->published ? date('c', $m->published) : ($article->createDate > 0 ? date('c', $article->createDate) : null),
            'dateModified' => null !== $m->modified ? date('c', $m->modified) : null,
        ]);
        if (count($crumbs) > 1) {
            $items = [];
            foreach ($crumbs as $i => [$name, $href]) {
                $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $href];
            }
            $graph[] = ['@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items];
        }
        if ('article' === $m->type && null !== Router::current()?->entry) {
            $graph[] = array_filter([
                '@type' => 'Article', '@id' => $url . '#article', 'headline' => $m->title, 'description' => $m->description,
                'image' => '' !== $image ? $image : null, 'inLanguage' => $lang, 'mainEntityOfPage' => ['@id' => $url . '#webpage'],
                'datePublished' => null !== $m->published ? date('c', $m->published) : null,
                'dateModified' => null !== $m->modified ? date('c', $m->modified) : null,
                'author' => is_array($m->author) ? ['@type' => 'Person', ...$m->author] : ['@id' => $orgId],
                'publisher' => ['@id' => $orgId],
            ]);
        }
        foreach ($m->jsonLd as $n) {
            if (isset($n['@id']) && str_starts_with((string) $n['@id'], '#')) {
                $n['@id'] = $url . $n['@id'];
            }
            $graph[] = $n;
        }

        return array_values(Extension::dispatch(new StructuredGraph($graph, $article, $m, $site)));
    }

    /** @return array<string, mixed> */
    private static function organization(Site $site, PageMeta $m, string $home, string $id): array
    {
        $o = $site->settings->organization;
        $node = ['@type' => $o['type'] ?? 'Organization', '@id' => $id, 'name' => $o['name'] ?? $m->siteName, 'url' => $o['url'] ?? $home];
        if (isset($o['logo'])) {
            $logo = Head::imageUrl((string) $o['logo']);
            if ('' !== $logo) {
                $node['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
            }
        }
        foreach (['legalName', 'email', 'telephone', 'vatID', 'sameAs'] as $k) {
            if (isset($o[$k])) {
                $node[$k] = $o[$k];
            }
        }
        if (isset($o['address'])) {
            $node['address'] = ['@type' => 'PostalAddress', ...$o['address']];
        }

        return $node;
    }

    /** @return list<array{0: string, 1: string}> */
    private static function breadcrumbs(Article $article, PageMeta $m, string $url, string $home, int $homeId): array
    {
        if ($article->id === $homeId && null === Router::current()?->entry) {
            return [];
        }
        $crumbs = [[Article::get($homeId, $article->languageId)->name ?? 'Start', $home]];
        $site = Sites::get(Routes::site($article->id, $article->languageId) ?? Site::MAIN) ?? Sites::main();
        $below = $site->isMain();
        foreach ($article->path as $cid) {
            if ($cid === $homeId || $cid === $site->root) {
                $below = true;
                continue;
            }
            if ($below && ($c = Category::get($cid, $article->languageId)) && $c->isOnline()) {
                $crumbs[] = [$c->name, Router::canonical($c->id, $article->languageId)];
            }
        }
        if ($article->id !== $homeId && (!$article->isStartArticle() || !in_array($article->id, $article->path, true))) {
            $crumbs[] = [$article->name, Router::canonical($article->id, $article->languageId)];
        }
        if (null !== Router::current()?->entry) {
            $crumbs[] = [(string) $m->title, $url];
        }

        return $crumbs;
    }
}
