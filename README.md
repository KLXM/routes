# routes

**REDAXO 6 AddOn :: adds to [yrewrite](https://github.com/yakamara/yrewrite) what is missing there.**
Compatible with [fluid](https://github.com/KLXM/fluid), but runs in every REDAXO 6 project with yrewrite 3.

Addresses, domains, SEO fields and `sitemap.xml` stay with yrewrite. routes adds:

| Feature | What it does |
|---|---|
| **llms.txt** | overview of the domain for AI assistants, optionally `llms-full.txt` with the texts |
| **Markdown** | every page as `/page.md` or with `Accept: text/markdown`, announced in the page head |
| **AI crawlers** | per domain: allow all, block training only, block all (in `robots.txt`) |
| **Link previews** | allow previews when sharing even if the domain is closed for search engines |
| **Redirects** | with wildcards (`/old/*` → `/new/*`), 301/302/303/307/308/410, expiry date, CSV import and export |
| **404 log** | the last 200 addresses with count, no IP, no referrer |
| **Shortlinks** | wished address or code, with clicks and expiry date |
| **IndexNow** | report changes to Bing, Yandex & co. (cronjob) |
| **SEO & AI** | advice for editors with a score, per page and for the domain |
| **One login** | log in to the backend once, logged in on all domains where it is switched on |
| **URL scheme** | per domain: ending (`/`, `.html`, none), path (all categories, own category only, name only), own language segments, category → first article, spelling (ASCII/Unicode, replacements, maximum length); preview with collision check, old addresses redirect with 301 |
| **App & icon** | per domain: favicon (ICO, SVG with dark mode), Apple touch icon, app icons (also maskable) from letters or a picture; theme-color light/dark; web app manifest per language with shortcuts; optional offline mode (service worker) |
| **SEO & GEO** | large preview images (`max-image-preview:large`), language versions in the sitemap (hreflang, x-default), content signals in `robots.txt`, speculation rules (preload pages, by HTTP header), `/.well-known/security.txt` |

With fluid plus, “SEO & AI”, shortlinks and switching the domain are also in the editor on the website.

![Settings per domain](docs/screenshots/domains.jpg)

![SEO & AI in the editor](docs/screenshots/seo-ki.jpg)

## Installation

```bash
composer require klxm/routes
php bin/console migrate
```

yrewrite 3 is installed along; create the domain there and set the `.htaccess`.

## Settings

In the backend under **yrewrite extras (routes) → Domains**, or in code. Code wins, the backend then only shows it:

```php
use Klxm\Routes\Attribute\AsRoutesDomain;
use Klxm\Routes\DomainDefinition;
use Klxm\Routes\DomainSettings;

#[AsRoutesDomain('www.example.org')]      // '*' = all domains without a class of their own
final class MainDomain extends DomainDefinition
{
    public function settings(DomainSettings $s): void
    {
        $s->ai = 'training';      // allow | training | all
        $s->llmsFull = true;
        $s->sso = true;
    }
}
```

URL scheme and app icon are under **URL scheme** and **App and icon**; in code in the same class:

```php
    public function scheme(SchemeSettings $s): void
    {
        $s->suffix = 'none';            // '' as yrewrite | '/' | '.html' | 'none'
        $s->path = 'category';          // full | category | flat
        $s->languages = "en = english";
    }

    public function app(AppSettings $s): void
    {
        $s->active = true;
        $s->text = 'M';
        $s->bg = '#1f2937';
        $s->font = __DIR__ . '/Inter-Bold.ttf';   // code only: font of the letters
    }
```

If the class overrides `scheme()` or `app()`, that section is read-only in the backend. GD with FreeType draws the icons; an
SVG as source needs Imagick (its own SVG renderer knows no gradients – then choose a PNG as picture and the SVG as
"SVG favicon"). The files are in `data/addons/routes/icons/`.

Redirects from code:

```php
#[AsRoutesRedirects('relaunch-2026')]     // second parameter: one domain only
final class Relaunch extends RedirectDefinition
{
    public function rules(): iterable
    {
        yield ['source' => '/old/contact.html', 'target' => 'redaxo://12'];
        yield ['source' => '/blog/*', 'target' => '/news/*', 'code' => 308];
        yield ['source' => '/campaign', 'code' => 410];
    }
}
```

Redirects only apply if yrewrite finds no page and no forward of its own. Further targets (`shop://…`) are registered by a
class with `#[AsRoutesLinkScheme]`. More in [docs/entwickler.md](docs/entwickler.md) (German).
