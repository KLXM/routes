# routes – addresses, websites, SEO and GEO for REDAXO 6

[Deutsch](README.de.md)

routes gives REDAXO 6 clean addresses, several websites with their own domains, current SEO and **GEO**: visibility
in the answers of AI assistants such as ChatGPT, Claude or Perplexity. Everything can be defined as a PHP class; the
backend is optional. [fluid](https://github.com/KLXM/fluid) uses routes for editing on the website.

> **Compatible with [fluid](https://github.com/KLXM/fluid)**, editing right on the website for REDAXO 6. routes works without fluid too. With [fluid plus](https://github.com/KLXM/fluid_plus) it is built in: switch websites and domains in the editor, one login for all domains, SEO and GEO advice for editors.

## Features

**Addresses**
- **Stable addresses:** the slug is made once from the name and stays when the page is renamed. A changed path gets an
  automatic 301 redirect, without chains.
- **One address per content:** any other spelling, suffix, domain or language prefix redirects to the canonical one.
- **Suffix of your choice:** none, `/`, `.html`, mixed or your own.
- **Schemes:** nested, flat (all pages on one level) or an own address per page.
- **Skip categories:** categories without content lead to their first subpage.
- **Slugs per language:** umlauts and accents are transliterated; Cyrillic, Chinese and other scripts are kept.
  Replacements such as `&` → "and" can be set per language.
- **Short Media Manager URLs:** `/media/{type}/{file}`.

**Websites and domains**
- **Several websites in one installation**, each with its own start point, languages, 404 page and settings. Plus
  landing pages and mirrors.
- **Domains:** a primary domain for all or selected languages (`example.com` English only, `example.ch` German and
  French), variants for stage and
  local development (never indexed), and aliases with a 301 to the primary domain.
- **Forced https** per domain.
- **One login for all domains:** log in once and work on the website of every domain, without third-party cookies.

**Records with their own address** (news, events, products …), as a class or as a profile in the backend:
- Conditions such as "online only".
- Publishing date and period, checked on every request.
- Address patterns with related tables (`/news/sports/summer-party`).
- Columns per language.
- Several mount points, with the canonical pointing to the first.
- Sub paths such as `/ical`.
- A page per record.
- noindex and canonical per record.

**Redirects**
- Codes 301, 302, 303, 307, 308 and 410, per website.
- Wildcard `*`, keep the query, expiry date.
- Targets: page, file, record or address.
- Chains are resolved when saving.
- Test an address, import and export as CSV.
- Rules as classes too (relaunch lists).
- Short links.
- 404 log without IP addresses and without attack scans.

**SEO per page**
- Title, description, image.
- noindex and nofollow.
- Canonical.
- Page as redirect.
- "Not in the sitemap".
- Page type for schema.org.
- Title template per website.

**Page head**
- Canonical.
- hreflang with `x-default`, reciprocal and for indexable pages only.
- Robots with `max-image-preview:large`.
- Open Graph and Twitter.
- schema.org as one linked graph: Organization, WebSite, WebPage, BreadcrumbList, Article.

**GEO**
- **robots.txt per website** with rules for AI crawlers: allow all, block training only, or block all.
- **llms.txt** and optionally **llms-full.txt**.
- **Markdown version of every page:** `/page.md` or `Accept: text/markdown`.
- **IndexNow** for Bing, Yandex and others (Bing also feeds the search of ChatGPT and Copilot).

**Sitemap per host**
- With hreflang and images.
- Split into parts from 45,000 addresses.
- Readable as a table in the browser.

**Advice for editors**
- A score and plain-language tips per page: title, description, image, amount of text, structure, alt texts, link
  texts, freshness.
- A list of open points across all pages.
- A technical check for admins (`routes:check`).

## Screenshots

| Advice for editors in the article (“SEO & KI”) | Check for admins |
|---|---|
| ![Article sidebar with a score of 63 out of 100 and tips on the description](docs/screenshots/seo-sidebar.png) | ![Page “Prüfung” with errors, warnings and hints](docs/screenshots/check.png) |

| Websites and domains | Redirects |
|---|---|
| ![Website with languages, title template, AI crawlers, llms.txt and Markdown version](docs/screenshots/sites.png) | ![New redirect with old address, target, type, website and expiry](docs/screenshots/redirects.png) |

## Installation

```bash
composer require klxm/routes
php bin/console migrate
```

routes and yrewrite can't be installed together; Composer prevents it (see [routes and yrewrite](#routes-and-yrewrite)).

Without any settings there is one website with all languages under the requested address. Websites, domains and
redirects are managed under **AddOns → Adressen & SEO** or in code.

## routes and yrewrite

[yrewrite](https://github.com/yakamara/yrewrite) is the proven addon for addresses and domains in REDAXO and just
right for many projects. routes takes a different approach: records with their own address, GEO and editing on the
website with fluid are part of its core.

Both do the same job: they decide which page belongs to an address. Running both at once means two addons answer the
same request, which leads to redirect loops and wrong 404 pages. That's why the packages exclude each other in
Composer, and a project uses one of them.

To move from yrewrite to routes, remove yrewrite and then install routes. Domains, redirects and SEO data are not
taken over automatically. The same applies the other way round.

## Web server

routes resolves addresses itself, so the web server must pass every request without a file to `public/index.php`. The
document root is always the `public` folder.

**Apache:** add these lines to `public/.htaccess` – the one of the REDAXO 6 Composer project (`redaxo/project`) does not
contain them:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [L]
</IfModule>
```

**nginx:**

```nginx
root /path/to/project/public;
index index.php;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
# short Media Manager URLs (/media/{type}/{file}): don't stop with =404
location /media/ {
    try_files $uri /index.php?$query_string;
    expires 30d;
}
```

**Pitfalls**
- Real files win: a `robots.txt`, `sitemap.xml` or `llms.txt` in `public/` hides the ones of routes. Delete them;
  `routes:check` warns about it.
- Rules that serve `.txt`, `.xml` or `.md` statically need the fallback to `/index.php?$query_string`.
- Behind a proxy PHP must detect https (`X-Forwarded-Proto`), otherwise "force https" redirects endlessly.
- All domains of an installation point to the same `public` folder (e.g. as domain aliases in Plesk).
- routes doesn't send HSTS, because it can't be undone; set it in the web server if you want it.

## In the template

```php
use Klxm\Routes\Seo\Head;

<title><?= escape(Head::title()) ?></title>
<?= Head::render() ?>
```

Important for GEO: put the main content into `<main>`. The Markdown version and the content check are made from it.

## In code

```php
#[AsRoutesSite('main', 'Muster GmbH')]
final class MainSite extends SiteDefinition
{
    public function config(): array
    {
        return [
            'domains' => ['www.example.de' => ['https' => true], 'example.de' => ['role' => 'alias'], 'www.example.com' => ['language' => 2, 'https' => true]],
            'settings' => ['ai' => 'training', 'description' => 'We build …'],
        ];
    }
}

#[AsRoutesSource('news', label: 'News')]
#[FromTable('rex_news', page: 12, param: 'news_id')]
#[Where('status', 1)]
#[Published(from: 'publish_date', until: 'publish_until')]
#[Slug('title')] #[Description('teaser')] #[Image('image')]
final class NewsRoutes extends TableSource {}
```

The developer reference is in German: [Für Entwickler](docs/entwickler.md), the concept in [Konzept](docs/konzept.md).

## Permissions

| Permission | Allows |
|---|---|
| `routes[]` | see the check and the 404 log |
| `routes[seo]` | change the SEO settings of pages |
| `routes[redirects]` | manage redirects and short links |
| `routes[sites]` | change websites, domains and their settings |

## Origin

routes grew out of fluid's routing, which started when yrewrite wasn't yet available for REDAXO 6 but fluid already
needed addresses. It later became an addon of its own and takes ideas from KLXM Studio, the TYPO3 site configuration, Yoast and Rank Math,
and the REDAXO addons YRewrite, yrewrite_scheme, URL, Virtual URLs and domain_sso.

## License

MIT, © KLXM Crossmedia GmbH
