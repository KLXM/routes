# routes – yrewrite extras

![routes für REDAXO 6 – yrewrite extras: SEO, GEO, Adressen und App-Icon je Domain](docs/screenshots/titel.png)

**REDAXO 6 AddOn :: SEO, GEO, URL-Schema, App-Icon und Weiterleitungen für [yrewrite](https://github.com/yakamara/yrewrite) 3.**

Kompatibel mit [fluid](https://github.com/KLXM/fluid), läuft aber in jedem REDAXO-6-Projekt mit yrewrite 3. Adressen,
Domains, SEO-Felder und `sitemap.xml` bleiben bei yrewrite – routes ergänzt, was dort fehlt, und baut nichts nach.
Alles lässt sich je Domain im Backend (**YRewrite → Extras**) einstellen oder im Code festlegen.

![Einstellungen je Domain](docs/screenshots/domains.jpg)

## Funktionen

### GEO – für KI-Assistenten
- **llms.txt** – Überblick der Domain für KI-Assistenten, auf Wunsch `llms-full.txt` mit den Texten
- **Markdown** – jede Seite als `/seite.md` oder mit `Accept: text/markdown`, angekündigt im Seitenkopf
- **KI-Crawler** – alle erlauben, nur Training sperren oder alle sperren (in der `robots.txt`)
- **Content-Signale** ([contentsignals.org](https://contentsignals.org)) in der `robots.txt`, passend zur KI-Einstellung

### SEO
- **SEO & KI** – Hinweise für Redakteure mit Punktzahl, je Seite und für die Domain
- **Große Vorschaubilder** – `max-image-preview:large`, `max-snippet:-1`, `max-video-preview:-1` im robots-Tag
- **Sprachfassungen in der Sitemap** – hreflang mit x-default
- **Linkvorschau** beim Teilen erlauben, auch wenn die Domain für Suchmaschinen gesperrt ist
- **IndexNow** – Änderungen an Bing, Yandex & Co. melden (Cronjob)
- **Speculation Rules** – Seiten vorausladen oder vorab anzeigen, per HTTP-Header ohne Inline-Skript
- **security.txt** unter `/.well-known/security.txt`

### Adressen
- **URL-Schema je Domain** – Endung (`/`, `.html`, keine), Pfad (alle Kategorien, nur die eigene, nur der Name),
  eigene Sprachkürzel (`en = english`), Kategorie zeigt ihren ersten Artikel, Schreibweise (ASCII/Unicode, Ersetzungen
  wie `& = und`, Höchstlänge). Vorschau mit Prüfung auf doppelte Adressen; alte Adressen leiten mit 301 weiter.
- **Weiterleitungen** – mit Platzhalter (`/alt/*` → `/neu/*`), 301/302/303/307/308/410, Ablaufdatum, CSV-Import und -Export
- **404-Protokoll** – die letzten 200 Adressen mit Anzahl, ohne IP und Referrer
- **Kurzlinks** – Wunschadresse oder Code, mit Klicks und Ablaufdatum

### App & Icon
- **Favicon** (`/favicon.ico`, `/favicon.svg` mit Farben für den Dunkelmodus), **Apple-Touch-Icon** und **App-Icons**
  (192, 512, maskierbar) aus Buchstaben oder einem Bild des Medienpools – mit Vorschau im Backend
- **theme-color** hell und dunkel
- **Web-App-Manifest** je Sprache mit Name, Kurzname, Beschreibung und Kurzbefehlen
- **Offline-Modus** (optional) – Service Worker mit Offline-Seite; Backend, Formulare und private Seiten bleiben außen vor

### Betrieb
- **Eine Anmeldung** – einmal im Backend anmelden, auf allen eingeschalteten Domains angemeldet
- **Code vor Datenbank** – jede Einstellung auch per Klasse (`#[AsRoutesDomain]`), das Backend zeigt sie dann nur an
- **Mit fluid plus** stehen „SEO & KI“, Kurzlinks, App & Icon und der Domainwechsel auch im Editor auf der Website

## Screenshots

| URL-Schema: Vorschau vor dem Speichern | App und Icon |
|---|---|
| ![URL-Schema](docs/screenshots/scheme.jpg) | ![App und Icon](docs/screenshots/app.jpg) |

| Regeln & 404 | SEO & KI im Editor (fluid plus) |
|---|---|
| ![Regeln & 404](docs/screenshots/redirects.jpg) | ![SEO & KI im Editor](docs/screenshots/seo-ki.jpg) |

## Installation

```bash
composer require klxm/routes
php bin/console migrate
```

yrewrite 3 wird mitinstalliert; dort Domain anlegen und `.htaccess` setzen.

## Einstellen

Im Backend unter **YRewrite → Extras → Einstellungen je Domain**, oder im Code. Der Code geht vor, das Backend zeigt ihn dann nur an:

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
