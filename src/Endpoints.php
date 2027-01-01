<?php

namespace Klxm\Routes;

use Redaxo\Core\Addon\ExtensionPoint\AddonsBooted;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\YRewrite;

use function header;
use function in_array;
use function preg_match;
use function rawurldecode;
use function str_ends_with;
use function str_starts_with;
use function substr;
use function trim;

use const PHP_URL_PATH;

/** Addresses routes answers itself, before or after yrewrite looked for a page */
final class Endpoints
{
    /** @internal Page of /seite.md (yrewrite shows it, {@see Markdown} turns it into text) */
    public static bool $markdown = false;

    private static bool $robots = false;

    /**
     * Before yrewrite looks at the request (it comes first at PACKAGES_INCLUDED): robots.txt is answered here, /seite.md
     * shows the page.
     *
     * @internal RoutesAddon::boot()
     */
    public static function boot(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest()) {
            return;
        }
        $request = Core::getRequest();
        $path = '/' . trim(rawurldecode($request->getPathInfo()), '/');
        if ('/robots.txt' === $path || 'robots' === Request::request('rex_yrewrite_func', 'string', '')) {
            self::$robots = true;
            $request->query->remove('rex_yrewrite_func');
            unset($_GET['rex_yrewrite_func'], $_REQUEST['rex_yrewrite_func']);
        } elseif (str_ends_with($path, '.md')) {
            YRewrite::init();
            $domain = Website::domain();
            $page = '/index.md' === $path ? '' : trim(substr($path, 0, -3), '/');
            $hit = Settings::of($domain)->markdown ? ('' === $page ? [$domain->getStartId(), $domain->getStartClang()] : Website::find($page, $domain)) : null;
            if (null !== $hit) {
                // yrewrite resolves the page's own address
                $query = (string) $request->getQueryString();
                $_SERVER['REQUEST_URI'] = (string) parse_url(Website::canonical($hit[0], $hit[1]), PHP_URL_PATH) . ('' !== $query ? '?' . $query : '');
                self::$markdown = true;
            }
        }
    }

    /** @internal */
    #[AsExtension(AddonsBooted::class, ExtensionLevel::Early)]
    public static function early(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest()) {
            return;
        }
        $path = '/' . trim(rawurldecode(Core::getRequest()->getPathInfo()), '/');
        if (!self::$robots && Sso::SWITCH_PATH !== $path && '' === Request::get(Sso::PARAM, 'string', '') && 1 !== preg_match('~^/[^/]+\.txt$~', $path)
            && !in_array($path, [...WebApp::PATHS, ModernSeo::SPECULATION_PATH, ModernSeo::SECURITY_PATH], true)) {
            return;
        }
        YRewrite::init();
        if (self::$robots) {
            Robots::send();
        }
        Sso::handle($path);
        $domain = Website::domain();
        if (in_array($path, ['/llms.txt', '/llms-full.txt'], true) && null !== ($text = Llms::text($domain, '/llms-full.txt' === $path))) {
            self::respond($text, 'text/plain; charset=utf-8', ['X-Robots-Tag: noindex']);
        }
        WebApp::handle($path, $domain);
        ModernSeo::handle($path, $domain);
        $s = Settings::of($domain);
        if ('' !== $s->indexNowKey && $path === '/' . $s->indexNowKey . '.txt') {
            self::respond($s->indexNowKey, 'text/plain; charset=utf-8');
        }
    }

    /** @internal No page found: redirects and shortlinks, else note the 404 */
    #[AsExtension(AddonsBooted::class, ExtensionLevel::Late)]
    public static function late(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest() || !str_starts_with(Response::getStatus(), '404') || '' !== Request::request('rex-api-call', 'string', '')
            || !in_array(Core::getRequest()->getMethod(), ['GET', 'HEAD'], true)) {
            return;
        }
        $request = Core::getRequest();
        $path = rawurldecode($request->getPathInfo());
        $domain = Website::domain()->getName();
        $hit = Redirects::match($path, (string) $request->getQueryString(), $domain);
        if (null === $hit) {
            Redirects::log404($path, $domain);

            return;
        }
        Redirects::hit((int) $hit['rule']['id']);
        if (410 === $hit['code']) {
            Response::setStatus('410 Gone');

            return;
        }
        header('Location: ' . (string) preg_replace_callback('~[^\x21-\x7E]+~', static fn (array $m): string => rawurlencode($m[0]), Website::absolute($hit['location'])), true, $hit['code']);
        header('Cache-Control: no-cache');
        exit;
    }

    /**
     * @internal Page head: Markdown version, favicon and web app, robots with large previews, speculation rules. yrewrite's
     * and fluid's head go through this extension point.
     */
    #[AsExtension('YREWRITE_SEO_TAGS')]
    public static function head(ExtensionPoint $ep): array
    {
        $tags = (array) $ep->subject;
        $article = Article::getCurrent();
        $domain = Website::domain();
        if (isset($tags['robots'])) {
            $tags['robots'] = ModernSeo::robots((string) $tags['robots'], $domain);
        }
        foreach (WebApp::tags($domain, $article?->languageId ?? Language::getCurrentId()) as $key => $tag) {
            $tags[$key] ??= $tag;
        }
        ModernSeo::speculationHeader($domain);
        if (null !== $article && !Website::noindex($article) && Settings::of(Website::domain())->markdown && !isset($tags['markdown'])) {
            $url = Website::canonical($article->id, $article->languageId);
            $md = $article->id === Website::domain()->getStartId() && $article->languageId === Website::domain()->getStartClang() ? rtrim($url, '/') . '/index.md' : rtrim((string) preg_replace('~\.html?$~', '', $url), '/') . '.md';
            $tags['markdown'] = '<link rel="alternate" type="text/markdown" href="' . \Redaxo\Core\View\escape($md) . '">';
        }

        return $tags;
    }

    /** @param list<string> $headers */
    public static function respond(string $body, string $type, array $headers = []): never
    {
        header('Content-Type: ' . $type);
        foreach ($headers as $h) {
            header($h);
        }
        echo $body;
        exit;
    }
}
