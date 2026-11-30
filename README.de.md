# routes

**REDAXO 6 AddOn :: ergänzt [yrewrite](https://github.com/yakamara/yrewrite) um das, was dort fehlt.**
Kompatibel mit [fluid](https://github.com/KLXM/fluid), läuft aber in jedem REDAXO-6-Projekt mit yrewrite 3.

Adressen, Domains, SEO-Felder und `sitemap.xml` bleiben bei yrewrite. routes bringt dazu:

| Funktion | Was sie macht |
|---|---|
| **llms.txt** | Überblick der Domain für KI-Assistenten, auf Wunsch `llms-full.txt` mit den Texten |
| **Markdown** | jede Seite als `/seite.md` oder mit `Accept: text/markdown`, angekündigt im Seitenkopf |
| **KI-Crawler** | je Domain: alle erlauben, nur Training sperren, alle sperren (in der `robots.txt`) |
| **Linkvorschau** | Vorschau beim Teilen erlauben, auch wenn die Domain für Suchmaschinen gesperrt ist |
| **Weiterleitungen** | mit Platzhalter (`/alt/*` → `/neu/*`), 301/302/303/307/308/410, Ablaufdatum, CSV-Import und -Export |
| **404-Protokoll** | die letzten 200 Adressen mit Anzahl, ohne IP und Referrer |
| **Kurzlinks** | Wunschadresse oder Code, mit Klicks und Ablaufdatum |
| **IndexNow** | Änderungen an Bing, Yandex & Co. melden (Cronjob) |
| **SEO & KI** | Hinweise für Redakteure mit Punktzahl, je Seite und für die Domain |
| **Eine Anmeldung** | einmal im Backend anmelden, auf allen eingeschalteten Domains angemeldet |

Mit fluid plus stehen „SEO & KI“, Kurzlinks und der Domainwechsel auch im Editor auf der Website.

![Einstellungen je Domain](docs/screenshots/domains.jpg)

![SEO & KI im Editor](docs/screenshots/seo-ki.jpg)

## Installation

```bash
composer require klxm/routes
php bin/console migrate
```

yrewrite 3 wird mitinstalliert; dort Domain anlegen und `.htaccess` setzen.

## Einstellen

Im Backend unter **yrewrite extras (routes) → Domains**, oder im Code. Der Code geht vor, das Backend zeigt ihn dann nur an:

```php
use Klxm\Routes\Attribute\AsRoutesDomain;
use Klxm\Routes\DomainDefinition;
use Klxm\Routes\DomainSettings;

#[AsRoutesDomain('www.example.org')]      // '*' = alle Domains ohne eigene Klasse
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

Weiterleitungen aus dem Code:

```php
#[AsRoutesRedirects('relaunch-2026')]     // zweiter Parameter: nur für eine Domain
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

Weiterleitungen gelten nur, wenn yrewrite keine Seite und keine eigene Weiterleitung findet. Weitere Ziele (`shop://…`) meldet
eine Klasse mit `#[AsRoutesLinkScheme]` an. Mehr in [docs/entwickler.md](docs/entwickler.md).

## Umstieg von der früheren Fassung (bis 1.0.0-beta.12)

Bis beta.12 war routes ein eigener Rewriter. Das ist entfallen: Adressen, Websites, SEO-Felder und Datensatz-Quellen macht
jetzt yrewrite (bzw. ein Rewriter für Datensätze). `php bin/console routes:import:yrewrite` überträgt Domain, SEO-Angaben und alte
Adressen nach yrewrite (mit fluid besser `fluid:import:routes`, es kennt auch Datensätze). Weiterleitungen und Kurzlinks bleiben in routes. Die alten Tabellen werden nicht gelöscht.
