# routes – Adressen, Websites, SEO und GEO für REDAXO 6

[English](README.md)

routes gibt REDAXO 6 schöne Adressen, mehrere Websites mit eigenen Domains, aktuelle SEO und **GEO**. GEO steht für
Sichtbarkeit in den Antworten von KI-Assistenten wie ChatGPT, Claude oder Perplexity. Alles lässt sich als PHP-Klasse
festlegen, das Backend ist optional. [fluid](https://github.com/KLXM/fluid) nutzt routes für das Bearbeiten auf der
Website.

> **Kompatibel mit [fluid](https://github.com/KLXM/fluid)**, dem Bearbeiten direkt auf der Website für REDAXO 6. routes funktioniert auch ohne fluid. Mit [fluid plus](https://github.com/KLXM/fluid_plus) ist es eingebunden: Websites und Domains im Editor wechseln, eine Anmeldung für alle Domains, SEO- und GEO-Hinweise für Redakteure.

## Was es kann

**Adressen**
- **Feste Adressen:** Der Slug entsteht einmal aus dem Namen und bleibt beim Umbenennen. Ändert sich ein Pfad, legt
  routes automatisch eine 301-Weiterleitung an, ohne Ketten.
- **Eine Adresse je Inhalt:** Andere Schreibweise, Endung, Domain oder Sprachpräfix leiten auf die kanonische Adresse.
- **Endung wählbar:** keine, `/`, `.html`, gemischt oder eine eigene.
- **Schemata:** verschachtelt, flach (alle Seiten auf einer Ebene) oder eigene Adresse je Seite.
- **Kategorien überspringen:** Kategorien ohne Inhalt leiten auf ihre erste Unterseite.
- **Adressen je Sprache:** Umlaute und Akzente werden umgeschrieben. Kyrillische, chinesische und andere Schriften
  bleiben erhalten. Ersetzungen wie `&` → „und“ lassen sich je Sprache festlegen.
- **Kurze Media-Manager-Adressen:** `/media/{typ}/{datei}`.

**Websites und Domains**
- **Mehrere Websites in einer Installation**, jede mit eigenem Startpunkt, eigenen Sprachen, eigener 404-Seite und
  eigenen Einstellungen. Dazu Landing-Pages und Spiegel.
- **Domains:** Hauptdomain für alle oder ausgewählte Sprachen (`example.com` nur Englisch, `example.ch` Deutsch und
  Französisch), Varianten für Stage und lokale
  Entwicklung (nie indexiert) sowie Aliase mit 301 auf die Hauptdomain.
- **https erzwingen** je Domain.
- **Eine Anmeldung für alle Domains:** einmal anmelden und auf jeder Domain im Frontend arbeiten, ohne
  Drittanbieter-Cookies.

**Datensätze mit eigener Adresse** (News, Termine, Produkte …), als Klasse oder als Profil im Backend:
- Bedingungen wie „nur online“.
- Veröffentlichungsdatum und -zeitraum, geprüft bei jeder Anfrage.
- Adressen aus Mustern mit verbundenen Tabellen (`/aktuelles/sport/sommerfest`).
- Spalten je Sprache.
- Mehrere Einhängepunkte mit Canonical auf den ersten.
- Zusatzpfade wie `/ical`.
- Seite je Datensatz.
- noindex und Canonical je Datensatz.

**Weiterleitungen**
- Codes 301, 302, 303, 307, 308 und 410, je Website.
- Platzhalter `*`, Parameter übernehmen, Ablaufdatum.
- Ziele: Seite, Datei, Datensatz oder Adresse.
- Ketten werden beim Speichern aufgelöst.
- Adresse testen, Import und Export als CSV.
- Regeln auch als Klasse (Relaunch-Listen).
- Kurzlinks.
- 404-Protokoll ohne IP-Adressen und ohne Angriffs-Scans.

**SEO je Seite**
- Titel, Beschreibung, Bild.
- noindex und nofollow.
- Canonical.
- Seite als Weiterleitung.
- „Nicht in der Sitemap“.
- Seitentyp für schema.org.
- Titel-Vorlage je Website.

**Seitenkopf**
- Canonical.
- hreflang mit `x-default`, nur gegenseitig und nur für indexierbare Seiten.
- Robots mit `max-image-preview:large`.
- Open Graph und Twitter.
- schema.org als verknüpfter Graph: Organization, WebSite, WebPage, BreadcrumbList, Article.

**GEO**
- **robots.txt je Website** mit Regeln für KI-Crawler: alle erlauben, nur Training sperren oder alle sperren.
- **llms.txt** und optional **llms-full.txt**.
- **Markdown-Fassung jeder Seite:** `/seite.md` oder `Accept: text/markdown`.
- **IndexNow** für Bing, Yandex und Co. (Bing speist auch die Suche von ChatGPT und Copilot).

**Sitemap je Host**
- Mit hreflang und Bildern.
- Ab 45.000 Adressen in Teilen.
- Im Browser als Tabelle lesbar.

**Hinweise für Redakteure**
- Wertung und verständliche Tipps je Seite: Titel, Beschreibung, Bild, Textmenge, Gliederung, Alt-Texte,
  Linktexte, Aktualität.
- Liste der offenen Punkte über alle Seiten.
- Technische Prüfung für Admins (`routes:check`).

## So sieht es aus

| Hinweise für Redakteure im Artikel („SEO & KI“) | Prüfung für Admins |
|---|---|
| ![Seitenleiste eines Artikels mit Wertung 63 von 100 und Tipps zur Beschreibung](docs/screenshots/seo-sidebar.png) | ![Seite „Prüfung“ mit Fehlern, Warnungen und Hinweisen](docs/screenshots/check.png) |

| Websites und Domains | Weiterleitungen |
|---|---|
| ![Website mit Sprachen, Titel-Vorlage, KI-Crawlern, llms.txt und Markdown-Fassung](docs/screenshots/sites.png) | ![Neue Weiterleitung mit alter Adresse, Ziel, Art, Website und Ablaufdatum](docs/screenshots/redirects.png) |

## Installation

```bash
composer require klxm/routes
php bin/console migrate
```

routes und yrewrite lassen sich nicht gemeinsam installieren, Composer verhindert das (siehe [routes und yrewrite](#routes-und-yrewrite)).

Ohne weitere Einstellungen gibt es eine Website mit allen Sprachen unter der aufgerufenen Adresse. Websites, Domains
und Weiterleitungen pflegen Sie unter **AddOns → Adressen & SEO** oder im Code.

## routes und yrewrite

[yrewrite](https://github.com/yakamara/yrewrite) ist das bewährte AddOn für Adressen und Domains in REDAXO und für
viele Projekte genau richtig. routes verfolgt einen anderen Ansatz: Datensätze mit eigener Adresse, GEO und die
Bearbeitung auf der Website mit fluid gehören hier zum Kern.

Beide lösen dieselbe Aufgabe: Sie entscheiden, welche Seite zu einer Adresse gehört. Laufen beide gleichzeitig,
antworten zwei AddOns auf dieselbe Anfrage. Das führt zu Weiterleitungsschleifen und falschen 404-Seiten. Deshalb
schließen sich die Pakete in Composer gegenseitig aus. Ein Projekt nutzt also eines von beiden.

Wer von yrewrite zu routes wechseln möchte, entfernt yrewrite und installiert danach routes. Domains,
Weiterleitungen und SEO-Angaben werden dabei nicht automatisch übernommen. Für den Wechsel in die andere Richtung
gilt dasselbe.

## Webserver

routes löst Adressen selbst auf. Der Webserver muss deshalb alle Anfragen, zu denen es keine Datei gibt, an
`public/index.php` geben. Die Wurzel ist immer der Ordner `public`.

**Apache:** In die `public/.htaccess` gehören diese Zeilen. Die `.htaccess` des Composer-Projekts von REDAXO 6
(`redaxo/project`) bringt sie nicht mit:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [L]
```

**nginx:**

```nginx
root /pfad/zum/projekt/public;
index index.php;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
# Kurze Adressen des Media Managers (/media/{typ}/{datei}): nicht mit =404 abbrechen
location /media/ {
    try_files $uri /index.php?$query_string;
    expires 30d;
}
location ~ \.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.5-fpm.sock;
}
```

**Fallstricke**
- Echte Dateien gewinnen: Liegen `robots.txt`, `sitemap.xml` oder `llms.txt` in `public/`, sieht routes die Anfrage
  nie. Löschen Sie sie. `routes:check` warnt davor.
- Regeln, die `.txt`, `.xml` oder `.md` statisch ausliefern (`location ~* \.(txt|xml|md)$ { try_files $uri =404; }`),
  brauchen den Rückfall auf `/index.php?$query_string`.
- Hinter einem Proxy muss PHP https erkennen (`X-Forwarded-Proto`), sonst leitet „https erzwingen“ endlos weiter.
- Alle Domains einer Installation zeigen auf denselben Ordner `public`, zum Beispiel als Alias-Domains in Plesk.
- HSTS setzt routes nicht, denn es lässt sich nicht zurücknehmen. Wer es will, setzt es im Webserver.

## Im Template

```php
use Klxm\Routes\Seo\Head;

<title><?= escape(Head::title()) ?></title>
<?= Head::render() ?>
```

Wichtig für GEO: Den Hauptinhalt in `<main>` setzen. Daraus entstehen die Markdown-Fassung und die Prüfung des Inhalts.

## Im Code festlegen

```php
#[AsRoutesSite('main', 'Muster GmbH')]
final class MainSite extends SiteDefinition
{
    public function config(): array
    {
        return [
            'domains' => ['www.muster.de' => ['https' => true], 'muster.de' => ['role' => 'alias'], 'www.muster.com' => ['language' => 2, 'https' => true]],
            'settings' => ['ai' => 'training', 'description' => 'Wir bauen …'],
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

Alle Möglichkeiten stehen in [Für Entwickler](docs/entwickler.md), das Konzept in [Konzept](docs/konzept.md).

## Rechte

| Recht | Darf |
|---|---|
| `routes[]` | Prüfung und 404-Protokoll sehen |
| `routes[seo]` | SEO-Einstellungen der Seiten ändern |
| `routes[redirects]` | Weiterleitungen und Kurzlinks pflegen |
| `routes[sites]` | Websites, Domains und Einstellungen ändern |

## Herkunft

routes ist aus dem Routing von fluid entstanden. Das begann, als es yrewrite für REDAXO 6 noch nicht gab, fluid aber
schon Adressen brauchte. Später wurde daraus ein eigenes AddOn. Es übernimmt Ideen aus KLXM Studio, der Site-Konfiguration von
TYPO3, Yoast und Rank Math sowie aus den REDAXO-AddOns YRewrite, yrewrite_scheme, URL, Virtual URLs und domain_sso.

## Lizenz

MIT, © KLXM Crossmedia GmbH
