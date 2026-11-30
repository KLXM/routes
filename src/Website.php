<?php

namespace Klxm\Routes;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\Seo;
use Yakamara\YRewrite\YRewrite;

use function in_array;
use function parse_url;
use function preg_match;
use function rtrim;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strrpos;
use function substr;
use function trim;

use const PHP_URL_HOST;

/** What routes needs to know about domains and pages – all of it comes from yrewrite. */
final class Website
{
    /** Domain of the current host, else of the current page, else yrewrite's default domain */
    public static function domain(): Domain
    {
        return YRewrite::getDomainByName(self::host()) ?? YRewrite::getCurrentDomain() ?? YRewrite::getDefaultDomain();
    }

    /** @return array<string, Domain> name => domain, without yrewrite's fallback domain if there are others */
    public static function domains(): array
    {
        $all = YRewrite::getDomains();
        if (count($all) > 1) {
            unset($all['default']);
        }

        return $all;
    }

    public static function host(): string
    {
        return Core::hasRequest() ? strtolower(Core::getRequest()->getHost()) : '';
    }

    public static function isLocal(string $host): bool
    {
        return 1 === preg_match('~(^|\.)(localhost|test|local|ddev\.site)$|^127\.|^\[?::1\]?$~i', $host);
    }

    public static function base(): string
    {
        if (!Core::hasRequest()) {
            return '';
        }
        $base = Core::getRequest()->getBasePath();

        return rtrim(Core::isBackend() ? substr($base, 0, (int) strrpos($base, '/')) : $base, '/');
    }

    public static function absolute(string $url): string
    {
        if (1 === preg_match('~^https?://~i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return (YRewrite::isHttps() ? 'https:' : 'http:') . $url;
        }
        $url = str_starts_with($url, './') ? substr($url, 1) : $url;
        $base = self::base();
        $path = '' !== $base && str_starts_with($url, $base . '/') ? substr($url, strlen($base)) : $url;
        $origin = Core::hasRequest() ? Core::getRequest()->getSchemeAndHttpHost() . $base : rtrim((string) Core::getProject()->baseUrl, '/');

        return $origin . (str_starts_with($path, '/') ? '' : '/') . $path;
    }

    public static function canonical(int $articleId, int $languageId): string
    {
        return self::absolute(str_replace('&amp;', '&', YRewrite::getFullUrlByArticleId($articleId, $languageId)));
    }

    /** Page and language of a path (as in the address bar): [article, language] */
    public static function find(string $path, ?Domain $domain = null): ?array
    {
        $path = trim($path, '/');
        $domain ??= self::domain();
        foreach ([$path, $path . '/', $path . '.html'] as $try) {
            $hit = YRewrite::getArticleIdByUrl($domain, $try);
            if (false !== $hit && [] !== $hit) {
                return [(int) array_key_first($hit), (int) reset($hit)];
            }
        }

        return null;
    }

    /**
     * Indexable pages of a domain.
     *
     * @return list<Article>
     */
    public static function pages(Domain $domain, ?int $languageId = null): array
    {
        $out = [];
        foreach (YRewrite::getPathsByDomain($domain->getName()) as $id => $paths) {
            foreach (array_keys($paths) as $lang) {
                if (null !== $languageId && $lang !== $languageId || $id === $domain->getNotfoundId() && $id !== $domain->getStartId()) {
                    continue;
                }
                $article = Article::get($id, $lang);
                if (null !== $article && true === Language::get($lang)?->isOnline() && $article->isOnlineIncludingParents() && $article->isPermitted() && !self::noindex($article)
                    && '' === trim((string) $article->getValue(Seo::$metaCanonicalUrlField))) {
                    $out[] = $article;
                }
            }
        }

        return $out;
    }

    public static function noindex(Article $article): bool
    {
        return in_array((int) $article->getValue(Seo::$metaIndexField), [-1, 2], true);
    }

    public static function title(Article $article): string
    {
        return new Seo($article->id, $article->languageId)->getTitle();
    }

    public static function description(Article $article): string
    {
        return new Seo($article->id, $article->languageId)->getDescription();
    }

    /** Domain of an absolute address */
    public static function ofUrl(string $url): ?Domain
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return '' !== $host ? YRewrite::getDomainByName($host) : null;
    }
}
