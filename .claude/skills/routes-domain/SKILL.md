---
name: routes-domain
description: Einstellungen einer yrewrite-Domain für routes im Code festlegen (#[AsRoutesDomain] + DomainDefinition: KI-Crawler, llms.txt, Markdown, IndexNow, Anmeldung, URL-Schema) und Weiterleitungen versioniert als Klasse anlegen (#[AsRoutesRedirects]). Verwenden, wenn ein Projekt SEO/GEO-Einstellungen oder eine Relaunch-Adressliste im Code statt im Backend pflegen soll.
---

# Domain-Einstellungen und Weiterleitungen im Code

Was im Code steht, gilt vor dem Backend (YRewrite → Extras); die Reiter zeigen es dann nur an. Domains selbst legt
yrewrite an – routes ergänzt nur Einstellungen je Domain.

## Einstellungen einer Domain

Klasse im `src/` des Projekts (Namespace `Project\`), die `ClassDiscovery` des Cores findet sie:

```php
namespace Project\Routes;

use Klxm\Routes\Attribute\AsRoutesDomain;
use Klxm\Routes\DomainDefinition;
use Klxm\Routes\DomainSettings;
use Klxm\Routes\SchemeSettings;

#[AsRoutesDomain('www.muster.de')]   // '*' = alle Domains ohne eigene Klasse; wiederholbar
final class MainDomain extends DomainDefinition
{
    public function settings(DomainSettings $s): void
    {
        $s->ai = 'training';          // allow, training (kein Training), all (alle KI-Crawler sperren)
        $s->llmsFull = true;          // /llms-full.txt
        $s->indexNow = true;
        $s->securityContact = 'mailto:security@muster.de';
    }

    // optional – überschreiben sperrt den Reiter „URL-Schema“ für diese Domain
    public function scheme(SchemeSettings $s): void
    {
        $s->suffix = '/';
        $s->path = 'flat';          // full, category, flat
    }
}
```

Alle Felder mit Standardwerten stehen in `src/DomainSettings.php` und `src/SchemeSettings.php`. Lesen:
`Klxm\Routes\Settings::of($domain)`, `Settings::scheme($name)`.

## Weiterleitungen als Klasse

Für Relaunch-Listen, versioniert mit dem Projekt; im Backend nur lesbar, Regeln aus der Datenbank gewinnen bei gleicher
Quelle:

```php
use Klxm\Routes\Attribute\AsRoutesRedirects;
use Klxm\Routes\RedirectDefinition;

#[AsRoutesRedirects('relaunch-2026', site: 'www.muster.de')]   // site '' = alle Domains
final class Relaunch extends RedirectDefinition
{
    public function rules(): iterable
    {
        yield ['source' => '/alt/kontakt.html', 'target' => 'redaxo://12'];
        yield ['source' => '/blog/*', 'target' => '/aktuelles/*', 'code' => 308];
        yield ['source' => '/aktion', 'code' => 410];
    }
}
```

Regeln greifen nur, wenn yrewrite keine Seite findet (404). Einfache 1:1-Weiterleitungen gehören weiter in
yrewrite (YRewrite → Weiterleitungen).

## Danach

`bin/console cache:clear`, dann im Backend unter YRewrite → Extras prüfen: Felder aus dem Code sind gesperrt.
Kontrolle im Browser: `/robots.txt`, `/llms.txt`, eine alte Adresse der Liste.
