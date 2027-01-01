# routes – yrewrite extras

![routes for REDAXO 6 – yrewrite extras: SEO, GEO, addresses and app icon per domain](docs/screenshots/titel.png)

**REDAXO 6 AddOn :: SEO, GEO, URL scheme, app icon and redirects for [yrewrite](https://github.com/yakamara/yrewrite) 3.**

Compatible with [fluid](https://github.com/KLXM/fluid), but runs in every REDAXO 6 project with yrewrite 3. Addresses,
domains, SEO fields and `sitemap.xml` stay with yrewrite – routes adds what is missing there and rebuilds nothing.
Everything can be set per domain in the backend (**YRewrite → Extras**) or defined in code.

![Settings per domain](docs/screenshots/domains.jpg)

## Features

### GEO – for AI assistants
- **llms.txt** – overview of the domain for AI assistants, optionally `llms-full.txt` with the texts
- **Markdown** – every page as `/page.md` or with `Accept: text/markdown`, announced in the page head
- **AI crawlers** – allow all, block training only or block all (in `robots.txt`)
- **Content signals** ([contentsignals.org](https://contentsignals.org)) in `robots.txt`, matching the AI setting

### SEO
- **SEO & AI** – advice for editors with a score, per page and for the domain
- **Large preview images** – `max-image-preview:large`, `max-snippet:-1`, `max-video-preview:-1` in the robots tag
- **Language versions in the sitemap** – hreflang with x-default
- **Link previews** when sharing, even if the domain is closed for search engines
- **IndexNow** – report changes to Bing, Yandex & co. (cronjob)
- **Speculation rules** – preload or prerender pages, by HTTP header without inline script
- **security.txt** at `/.well-known/security.txt`

### Addresses
- **URL scheme per domain** – ending (`/`, `.html`, none), path (all categories, own category only, name only), own
  language segments (`en = english`), category shows its first article, spelling (ASCII/Unicode, replacements like
  `& = and`, maximum length). Preview with a check for duplicate addresses; old addresses redirect with 301.
- **Redirects** – with wildcards (`/old/*` → `/new/*`), 301/302/303/307/308/410, expiry date, CSV import and export
- **404 log** – the last 200 addresses with count, no IP, no referrer
- **Shortlinks** – wished address or code, with clicks and expiry date

### App & icon
- **Favicon** (`/favicon.ico`, `/favicon.svg` with dark mode colours), **Apple touch icon** and **app icons**
  (192, 512, maskable) from letters or a picture of the media pool – with a preview in the backend
- **theme-color** light and dark
- **Web app manifest** per language with name, short name, description and shortcuts
- **Offline mode** (optional) – service worker with an offline page; backend, forms and private pages are left out

### Operation
- **One login** – log in to the backend once, logged in on all domains where it is switched on
- **Code before database** – every setting also by class (`#[AsRoutesDomain]`), the backend then only shows it
- **With fluid plus**, “SEO & AI”, shortlinks, app & icon and switching the domain are also in the editor on the website

## Screenshots

| URL scheme: preview before saving | App and icon |
|---|---|
| ![URL scheme](docs/screenshots/scheme.jpg) | ![App and icon](docs/screenshots/app.jpg) |

| Rules & 404 | SEO & AI in the editor (fluid plus) |
|---|---|
| ![Rules & 404](docs/screenshots/redirects.jpg) | ![SEO & AI in the editor](docs/screenshots/seo-ki.jpg) |

## Installation

```bash
composer require klxm/routes
php bin/console migrate
```

yrewrite 3 is installed along; create the domain there and set the `.htaccess`.

## Settings

In the backend under **YRewrite → Extras → Settings per domain**, or in code. Code wins, the backend then only shows it:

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
