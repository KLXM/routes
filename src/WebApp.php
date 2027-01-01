<?php

namespace Klxm\Routes;

use Klxm\Routes\ExtensionPoint\AppName;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\Domain;

use function array_map;
use function header;
use function in_array;
use function json_encode;
use function mb_substr;
use function parse_url;
use function preg_match;
use function readfile;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function trim;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_URL_PATH;

/**
 * Favicon, app icons, web app manifest and offline mode of a domain: the files routes answers and the tags in the page
 * head. Settings in {@see AppSettings} (domain) and {@see AppLanguage} (name per language).
 */
final class WebApp
{
    /** Addresses routes answers for the web app (below the domain's base) */
    public const array PATHS = ['/favicon.ico', '/favicon.svg', '/apple-touch-icon.png', '/apple-touch-icon-precomposed.png', '/icon-32.png', '/icon-192.png',
        '/icon-512.png', '/icon-maskable-512.png', '/manifest.webmanifest', '/sw.js', '/offline.html'];

    /** Name of the website in a language: setting, else yrewrite's title scheme without the page title, else the host */
    public static function name(Domain $domain, int $languageId): string
    {
        $name = trim(Settings::appLanguage($domain->getName(), $languageId)->name);
        if ('' === $name && $languageId !== $domain->getStartClang()) {
            $name = trim(Settings::appLanguage($domain->getName(), $domain->getStartClang())->name);
        }
        $set = '' !== $name;
        if (!$set) {
            $name = trim(str_replace('%T', '', $domain->getTitle()), " \t-–—|/·:");
        }
        if ('' === $name) {
            $name = 'default' === $domain->getName() ? Website::host() : $domain->getName();
        }

        return trim((string) Extension::dispatch(new AppName($name, $domain, $languageId, $set))) ?: $name;
    }

    public static function shortName(Domain $domain, int $languageId): string
    {
        $short = trim(Settings::appLanguage($domain->getName(), $languageId)->shortName);

        if ('' !== $short) {
            return $short;
        }
        $name = self::name($domain, $languageId);
        if (mb_strlen($name) <= 12) {
            return $name;
        }
        // cut at a word boundary instead of mid-word
        $cut = mb_substr($name, 0, 13);
        $space = mb_strrpos($cut, ' ');

        return false !== $space && $space > 0 ? rtrim(mb_substr($cut, 0, $space)) : mb_substr($name, 0, 12);
    }

    /**
     * Tags for the page head.
     *
     * @return array<string, string>
     */
    public static function tags(Domain $domain, int $languageId): array
    {
        $s = Settings::app($domain->getName());
        if (!$s->active) {
            return [];
        }
        $base = Website::base();
        $v = '?v=' . $s->version();
        $e = \Redaxo\Core\View\escape(...);
        $tags = [
            'icon' => '<link rel="icon" href="' . $e($base . '/favicon.ico' . $v) . '" sizes="32x32">',
        ];
        if (AppIcons::hasSvg($s)) {
            $tags['icon:svg'] = '<link rel="icon" href="' . $e($base . '/favicon.svg' . $v) . '" type="image/svg+xml">';
        }
        $tags['apple-touch-icon'] = '<link rel="apple-touch-icon" href="' . $e($base . '/apple-touch-icon.png' . $v) . '">';
        if ($s->dark) {
            $tags['theme-color'] = '<meta name="theme-color" content="' . $e($s->theme) . '" media="(prefers-color-scheme: light)">';
            $tags['theme-color:dark'] = '<meta name="theme-color" content="' . $e($s->themeDark) . '" media="(prefers-color-scheme: dark)">';
        } else {
            $tags['theme-color'] = '<meta name="theme-color" content="' . $e($s->theme) . '">';
        }
        $tags['apple-mobile-web-app-title'] = '<meta name="apple-mobile-web-app-title" content="' . $e(self::shortName($domain, $languageId)) . '">';
        if ($s->manifest) {
            $tags['manifest'] = '<link rel="manifest" href="' . $e($base . '/manifest.webmanifest?lang=' . $languageId . '&v=' . $s->version()) . '">';
        }
        if ($s->manifest && $s->offline) {
            $tags['serviceworker'] = '<script src="' . $e(RoutesAddon::instance()->getAssetsUrl('app.js')) . '" data-sw="' . $e($base . '/sw.js') . '" defer></script>';
        }

        return $tags;
    }

    /** @return array<string, mixed> */
    public static function manifest(Domain $domain, int $languageId): array
    {
        $s = Settings::app($domain->getName());
        $lang = Settings::appLanguage($domain->getName(), $languageId);
        $base = Website::base();
        $v = '?v=' . $s->version();
        $start = self::path(Website::canonical($domain->getStartId(), $languageId));
        $icon = static fn (string $file, int $size, string $purpose): array => ['src' => $base . '/' . $file . $v, 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => $purpose];
        $icons = [$icon('icon-192.png', 192, 'any'), $icon('icon-512.png', 512, 'any'), $icon('icon-maskable-512.png', 512, 'maskable')];
        if (AppIcons::hasSvg($s)) {
            $icons[] = ['src' => $base . '/favicon.svg' . $v, 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'];
        }
        $m = [
            'id' => $start,
            'name' => self::name($domain, $languageId),
            'short_name' => self::shortName($domain, $languageId),
            'lang' => Language::get($languageId)?->code ?? 'de',
            'dir' => 'ltr',
            'start_url' => $start,
            'scope' => $base . '/',
            'display' => in_array($s->display, ['browser', 'minimal-ui', 'standalone'], true) ? $s->display : 'standalone',
            'background_color' => $s->background,
            'theme_color' => $s->theme,
            'icons' => $icons,
        ];
        $description = trim($lang->description) ?: trim(Settings::of($domain)->description) ?: $domain->getDescription();
        if ('' !== $description) {
            $m['description'] = $description;
        }
        if ([] !== ($shortcuts = $s->shortcutList())) {
            $m['shortcuts'] = array_map(static fn (array $sc): array => [
                'name' => $sc['name'],
                'url' => self::path(Website::absolute(1 === preg_match('~^redaxo://(\d+)~', $sc['url'], $hit) ? Website::canonical((int) $hit[1], $languageId) : $sc['url'])),
                'icons' => [['src' => $base . '/icon-192.png' . $v, 'sizes' => '192x192', 'type' => 'image/png']],
            ], $shortcuts);
        }

        return $m;
    }

    /** Service worker: pages network first (else the copy, else the offline page), own static files from the cache */
    public static function serviceWorker(Domain $domain): string
    {
        $s = Settings::app($domain->getName());
        if (!$s->active || !$s->manifest || !$s->offline) {
            // switched off: remove a worker installed before
            return "self.addEventListener('install', () => self.skipWaiting());\n"
                . "self.addEventListener('activate', e => e.waitUntil(caches.keys().then(k => Promise.all(k.filter(n => n.startsWith('routes-')).map(n => caches.delete(n))))"
                . ".then(() => self.registration.unregister()).then(() => self.clients.matchAll()).then(c => c.forEach(w => w.navigate(w.url)))));\n";
        }
        $base = Website::base();
        $template = (string) File::get(RoutesAddon::instance()->getPath('resources/sw.js'));

        return str_replace(['__VERSION__', '__BASE__', '__OFFLINE__'], [
            $s->version() . '-' . RoutesAddon::instance()->getVersion(),
            (string) json_encode($base),
            (string) json_encode($base . '/offline.html'),
        ], $template);
    }

    /** Page without network: name, note, link to the start page – no outside resources */
    public static function offline(Domain $domain, int $languageId): string
    {
        $s = Settings::app($domain->getName());
        $lang = Language::get($languageId)?->code ?? 'de';
        $de = str_starts_with($lang, 'de');
        $e = \Redaxo\Core\View\escape(...);
        $name = self::name($domain, $languageId);
        $nonce = Response::getNonce();

        return '<!doctype html><html lang="' . $e($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $e($name) . '</title><link rel="icon" href="' . $e(Website::base() . '/favicon.ico?v=' . $s->version()) . '">'
            . '<style nonce="' . $e($nonce) . '">body{margin:0;min-height:100vh;display:grid;place-items:center;font:1.1rem/1.5 system-ui,sans-serif;background:' . $e($s->background) . ';color:#1f2937;text-align:center}'
            . 'main{padding:2rem;max-width:32rem}img{width:96px;height:96px}a{color:inherit}</style></head><body><main>'
            . '<img src="' . $e(Website::base() . '/icon-192.png?v=' . $s->version()) . '" alt=""><h1>' . $e($name) . '</h1>'
            . '<p>' . ($de ? 'Du bist gerade offline. Sobald die Verbindung wieder steht, geht es weiter.' : 'You are offline right now. The page will be back as soon as the connection is.') . '</p>'
            . '<p><a href="' . $e(self::path(Website::canonical($domain->getStartId(), $languageId))) . '">' . ($de ? 'Nochmal versuchen' : 'Try again') . '</a></p>'
            . '</main></body></html>';
    }

    /**
     * Answers the web app's addresses.
     *
     * @internal Endpoints::early()
     */
    public static function handle(string $path, Domain $domain): void
    {
        if (!in_array($path, self::PATHS, true)) {
            return;
        }
        $s = Settings::app($domain->getName());
        if ('/sw.js' === $path) {
            Endpoints::respond(self::serviceWorker($domain), 'text/javascript; charset=utf-8', ['Cache-Control: no-cache', 'Service-Worker-Allowed: ' . Website::base() . '/']);
        }
        if (!$s->active) {
            return;
        }
        $languageId = self::language($domain);
        if ('/manifest.webmanifest' === $path) {
            if ($s->manifest) {
                Endpoints::respond((string) json_encode(self::manifest($domain, $languageId), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'application/manifest+json; charset=utf-8', ['Cache-Control: public, max-age=3600']);
            }

            return;
        }
        if ('/offline.html' === $path) {
            Endpoints::respond(self::offline($domain, $languageId), 'text/html; charset=utf-8', ['Cache-Control: no-cache', 'X-Robots-Tag: noindex']);
        }
        $file = match ($path) {
            '/apple-touch-icon-precomposed.png' => 'apple-touch-icon.png',
            default => trim($path, '/'),
        };
        $found = AppIcons::file($domain->getName(), $s, $file, self::name($domain, $domain->getStartClang()));
        if (null === $found) {
            return;
        }
        $type = match (true) {
            str_ends_with($file, '.ico') => 'image/x-icon',
            str_ends_with($file, '.svg') => 'image/svg+xml',
            default => 'image/png',
        };
        $fresh = ($_GET['v'] ?? '') === $s->version();
        header('Content-Type: ' . $type);
        header('Cache-Control: public, max-age=' . ($fresh ? '31536000, immutable' : '86400'));
        header('X-Content-Type-Options: nosniff');
        if ('image/svg+xml' === $type) {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
        }
        readfile($found);
        exit;
    }

    private static function language(Domain $domain): int
    {
        $id = (int) ($_GET['lang'] ?? 0);

        return in_array($id, $domain->getClangs(), true) ? $id : $domain->getStartClang();
    }

    private static function path(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return '' !== $path ? $path : '/';
    }
}
