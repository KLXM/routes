---
name: routes-website
description: Weitere Website, Domain, Sprach-Domain, Stage- oder lokale Variante mit routes im Code festlegen (#[AsRoutesSite] + SiteDefinition) und Adress-Einstellungen in Project::configure() setzen. Verwenden, wenn ein Projekt mehrere Domains oder Websites in einer Installation braucht oder Domains versioniert statt im Backend gepflegt werden sollen.
---

# Website und Domains im Code

Eine Website ist ein Startpunkt im Seitenbaum mit eigenen Domains, Sprachen, 404-Seite und Einstellungen. Die
Haupt-Website hat die Kennung `main` und keinen Startpunkt. Websites aus Code ersetzen gleichnamige aus der
Datenbank und sind im Backend (AddOns → Adressen & SEO → Websites & Domains) und in fluid nur lesbar.

## Schritte

1. **Startpunkt und Sprachen klären:** Kategorie-ID der neuen Website (`root`), Sprach-IDs (erste ohne Präfix),
   404-Seite (`notfound`).
2. **Klasse im Projekt anlegen**, z. B. `src/Routes/ShopSite.php` (Namespace `Project\`), oder im eigenen AddOn:

```php
<?php

namespace Project\Routes;

use Klxm\Routes\AsRoutesSite;
use Klxm\Routes\SiteDefinition;

#[AsRoutesSite('shop', 'Muster Shop')]
final class ShopSite extends SiteDefinition
{
    public function config(): array
    {
        return [
            'root' => 42,
            'languages' => [1, 2],
            'notfound' => 99,
            'domains' => [
                'shop.muster.de' => ['https' => true],
                'shop.muster.com' => ['languages' => [2], 'https' => true],   // nur Englisch, ohne Präfix
                'muster-shop.de' => ['role' => 'alias'],                       // 301 auf die Hauptdomain
                'shop.muster.localhost' => ['role' => 'variant'],              // lokal/Stage, nie indexiert
            ],
            'settings' => [
                'title' => '{title} {sep} {site}',
                'description' => 'Kaffee aus Musterstadt',
                'ai' => 'training',            // allow · training · all (KI-Crawler in robots.txt)
                'organization' => ['type' => 'Store', 'name' => 'Muster Shop'],
            ],
        ];
    }
}
```

   - Kennung: Kleinbuchstaben, Ziffern, `-`, `_`. Für die Haupt-Website `#[AsRoutesSite('main', …)]` ohne `root`.
   - Weitere Schlüssel: `single` (nur der Startpunkt, Landing-Page), `mirror` (spiegelt Seiten der Haupt-Website,
     Canonical bleibt dort).
   - Domain-Rollen: `primary` (Standard), `variant`, `alias`. Eine Domain ohne Optionen geht auch als reiner Host
     (`'domains' => ['shop.muster.de']`).
   - `settings`: alle Felder von `Klxm\Routes\SiteSettings` (`locked`, `previews`, `llms`, `llmsFull`, `markdown`,
     `robots`, `indexNow`, `prefixes`, `flat`, `skipCategories` …), Bedeutung in den Docblocks dort.
3. **Wichtig:** Eine Website übernimmt ihre Seiten erst, wenn sie eine Domain hat. Ändern sich dadurch Adressen,
   legt routes 301-Weiterleitungen an. Ruft jemand eine Sprache auf einer nicht zuständigen Domain auf, leitet routes
   per 301 auf die zuständige.
4. **Webserver:** Alle Domains zeigen auf denselben Ordner `public` (z. B. Alias-Domains), unbekannte Pfade gehen an
   `public/index.php` (README → „Webserver“). Hinter einem Proxy muss PHP https erkennen, sonst endlose Weiterleitung.

## Einstellungen des Projekts (für alle Websites)

In `Project::configure()` des Projekts (`src/Project.php`):

```php
use Klxm\Routes\Router;
use Klxm\Routes\RoutingConfig;
use Klxm\Routes\UrlFormat;

Router::$config = new RoutingConfig(
    format: UrlFormat::html(),   // none() · slash() · html() · mixed() · suffix('.htm')
    sso: true,                   // eine Anmeldung für alle Domains
);
```

Weitere Optionen (`cache`, `redirectBy`, `mediaUrls`, `slugs`) in `src/RoutingConfig.php`, Seitenkopf über
`Head::$config = new HeadConfig(…)` (`docs/entwickler.md` → „Einstellungen des Projekts“). Eine geänderte Endung
leitet alte Adressen per 301 um.

## Zur Laufzeit

`Router::site()`, `Router::domain()`, `Router::home($site)`, `Router::prefix($lang)`; Verwaltung eigener Oberflächen
über `Sites::all()`, `Sites::get('shop')`, `Sites::domainsOf($site)`.

## Prüfen

```bash
bin/console cache:clear        # neue Klasse finden
bin/console routes:rebuild
bin/console routes:check       # Domains, Canonical, Weiterleitungen; Exit-Code 1 bei Fehlern
```

Danach je Domain aufrufen: Startseite, eine Unterseite, eine fremde Sprache (301), Alias (301), `robots.txt`,
`sitemap.xml`. Lokal Varianten wie `*.localhost` nutzen. In Beispielen und öffentlichen Repos keine echten
Kunden-Domains (`muster.de`, `example.org`).
