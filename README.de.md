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
| **URL-Schema** | je Domain: Endung (`/`, `.html`, keine), Pfad (alle Kategorien, nur die eigene, nur der Name), eigene Sprachkürzel, Kategorie → erster Artikel, Schreibweise (ASCII/Unicode, Ersetzungen, Höchstlänge); Vorschau mit Kollisionsprüfung, alte Adressen leiten mit 301 weiter |
| **App & Icon** | je Domain: Favicon (ICO, SVG mit Dunkelmodus), Apple-Touch-Icon, App-Icons (auch maskierbar) aus Buchstaben oder einem Bild; theme-color hell/dunkel; Web-App-Manifest je Sprache mit Kurzbefehlen; optional Offline-Modus (Service Worker) |
| **SEO & GEO** | große Vorschaubilder (`max-image-preview:large`), Sprachfassungen in der Sitemap (hreflang, x-default), Content-Signale in der `robots.txt`, Speculation Rules (Seiten vorausladen, per HTTP-Header), `/.well-known/security.txt` |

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

URL-Schema und App-Icon stehen unter **URL-Schema** und **App und Icon**; im Code in derselben Klasse:

```php
    public function scheme(SchemeSettings $s): void
    {
        $s->suffix = 'none';            // '' wie yrewrite | '/' | '.html' | 'none'
        $s->path = 'category';          // full | category | flat
        $s->languages = "en = english";
    }

    public function app(AppSettings $s): void
    {
        $s->active = true;
        $s->text = 'M';
        $s->bg = '#1f2937';
        $s->font = __DIR__ . '/Inter-Bold.ttf';   // nur im Code: Schrift der Buchstaben
    }
```

Überschreibt die Klasse `scheme()` oder `app()`, ist der Bereich im Backend nur lesbar. Icons zeichnet GD mit FreeType; SVG als
Quelle braucht Imagick (dessen eigener SVG-Renderer kennt keine Farbverläufe – dann ein PNG als Bild und das SVG als
„SVG-Favicon“ wählen). Die Dateien liegen unter `data/addons/routes/icons/`.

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
