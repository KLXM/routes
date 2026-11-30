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

## Coming from the earlier version (up to 1.0.0-beta.12)

Up to beta.12 routes was a rewriter of its own. That is gone: addresses, websites, SEO fields and record sources are now
yrewrite’s task (or that of a rewriter for records). `php bin/console routes:import:yrewrite` takes the domain, SEO values and
old addresses over to yrewrite (with fluid rather `fluid:import:routes`, it also knows records). Redirects and shortlinks stay in routes. The old tables are not deleted.
