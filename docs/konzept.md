# Konzept

routes bringt schöne Adressen, mehrere Websites, SEO und GEO in REDAXO 6, und zwar als ein AddOn. Es funktioniert ohne
weitere AddOns. Oberflächen wie fluid nutzen dieselbe PHP-API wie das Backend.

## Grundsätze

- **REDAXO-6-Stil:** Erweiterungen sind Klassen mit Attribut (`#[AsRoutesSite]`, `#[AsRoutesSource]`, `#[AsRoutesEndpoint]`,
  `#[AsRoutesLinkScheme]`). Extension Points sind Klassen, Einstellungen des Projekts unveränderliche Objekte
  (`Router::$config`).
- **Stabile Adressen:** Ein Slug entsteht einmal aus dem Namen und bleibt beim Umbenennen. Ändert sich ein Pfad,
  entsteht automatisch eine 301-Weiterleitung, höchstens ein Sprung.
- **Eine Adresse je Inhalt:** Jede andere Schreibweise, Endung, Domain oder jedes Sprachpräfix leitet auf die
  kanonische Adresse.
- **Nur echte Signale:** kein `changefreq`, keine `priority`, keine Meta-Keywords. `lastmod` ist die Änderung des
  Inhalts.
- **Datensparsam:** Das 404-Protokoll speichert Pfad und Zahl, keine IP-Adressen und keinen Referrer.

## Modell

### Website (Site)

Eine Installation kann mehrere Websites haben, ähnlich wie die Site-Konfiguration in TYPO3.

| Feld | Bedeutung |
|---|---|
| `key`, `name` | Kennung und Name (Titel-Zusatz, Organization, llms.txt) |
| `root` | Startpunkt im Seitenbaum. `0` ist die Haupt-Website, sie hat alles, was keiner anderen gehört. |
| `single` | nur die Startseite selbst, ohne Unterseiten (Landing-Page) |
| `canonical` | `own` ist der Normalfall. `main` heißt: Die Seiten bleiben kanonisch auf der Haupt-Website, diese Website spiegelt sie nur. |
| `notfound` | eigene 404-Seite, sonst die des Systems |
| `languages` | Sprachen der Website, die erste ist die Standardsprache ohne Präfix |
| Einstellungen | Titel-Vorlage, robots-Zusätze, KI-Crawler, llms.txt, Organization, IndexNow |

Eine Seite gehört zur Website mit dem tiefsten Startpunkt über ihr. Liegt dieser Startpunkt auf `single`, gilt das
nur für die Startseite selbst.

Pfade werden **relativ zur Website** gespeichert. Der Startpunkt ist `/`, die Unterseiten liegen darunter. Zwei
Websites dürfen also beide `/kontakt` haben.

Websites lassen sich auch im Code festlegen, mit `#[AsRoutesSite('shop')]` und einer Klasse, die `SiteDefinition`
erweitert. Eine Website aus dem Code geht der aus der Datenbank vor und ist im Backend nur lesbar, so wie die Profile
bei TipTap.

### Domains

| Rolle | Bedeutung |
|---|---|
| `primary` | kanonische Adresse einer Website – für alle Sprachen oder ausgewählte (z. B. `example.com` → Englisch, `example.ch` → Deutsch und Französisch; die erste ohne Präfix) |
| `variant` | wird ohne Weiterleitung ausgeliefert, kanonisch bleibt die Hauptdomain (Stage, `shop.localhost`) |
| `alias` | 301 auf die Hauptdomain der Website, der Pfad bleibt erhalten (`www.` ↔ ohne, alte Domains) |

Jede Domain hat einen eigenen Schalter „https erzwingen“. Lokale Hosts (`localhost`, `*.localhost`, `*.test`,
`127.*`) werden nie weitergeleitet.

**Adresse einer Sprache:** Es gilt die Hauptdomain für genau diese Sprache, dann eine, deren erste Sprache sie ist, dann
eine, die sie auflistet, zuletzt die für alle Sprachen. Die erste Sprache einer Domain hat kein Präfix, die anderen `/{code}`.

**Ohne Domains** gibt es eine Website mit allen Sprachen unter der aufgerufenen Adresse. Das funktioniert sofort.

**Unbekannter Host:** Er zeigt die Haupt-Website. Kanonisch bleibt die Hauptdomain, eine Weiterleitung gibt es nicht.
Für die lokale Entwicklung mit mehreren Websites trägt man Varianten ein, z. B. `shop.localhost`.

### Seiten-Einstellungen (SEO je Seite und Sprache)

Diese Angaben stehen in `rex_routes_page`:

- Titel, Beschreibung und Vorschaubild.
- Robots: `index`/`noindex`, `follow`/`nofollow`.
- Canonical: leer heißt Selbstverweis. Sonst eine Seite (`redaxo://12`), eine Adresse oder ein Link-Schema. Eine
  Seite mit fremdem Canonical fällt aus Sitemap, hreflang und llms.txt.
- Weiterleitung („Seite als Weiterleitung“): Ziel und Code. Redakteure sehen die Seite trotzdem, die Weiterleitung
  greift nur für Besucher.
- „Nicht in der Sitemap“ und der Seitentyp für schema.org (`WebPage`, `AboutPage`, `ContactPage`, `FAQPage`,
  `CollectionPage` …).

### Weiterleitungen

Jede Weiterleitung hat diese Angaben:

- **Quelle:** exakt oder mit `*` für den Rest, wahlweise mit Query.
- **Website:** leer heißt alle.
- **Ziel:** Seite, Adresse, Datei aus dem Medienpool oder jedes registrierte Link-Schema.
- **Code:** 301, 302, 303, 307, 308 oder 410.
- **Weitere Angaben:** „Query übernehmen“, Ablaufdatum, Notiz, Herkunft (`manual`, `auto`, `short`, `import`),
  Trefferzahl, letzter Treffer.

Kurzlinks sind Weiterleitungen mit der Herkunft `short`.

Ketten löst routes beim Speichern auf, Schleifen werden abgelehnt. Es gibt „Adresse testen“, zeigt, welche Regel
greift, sowie Import und Export als CSV.

### Link-Schemata

`redaxo://ID` und `media://datei.pdf` sind eingebaut. AddOns melden weitere Schemata an (`#[AsRoutesLinkScheme('detail')]`).
Sie gelten für Weiterleitungen, Canonical, Seiten-Weiterleitungen und Editoren.

## Ablauf einer Anfrage

1. Frühe Endpunkte (SSE, MCP …).
2. Den Host bestimmen. Ist er ein Alias, folgt eine 301 auf die Hauptdomain. Ist https erzwungen, folgt eine 301 auf
   https.
3. Website und Sprache bestimmen (Domain der Sprache oder Präfix).
4. Endpunkte der Website: `sitemap.xml`, `robots.txt`, `llms.txt`, Schlüssel-Datei von IndexNow, `/media/…` und
   Endpunkte der AddOns.
5. Die Endung abtrennen. Bei `.md` gibt es die Markdown-Fassung der Seite.
6. Die Adresse auflösen, in dieser Reihenfolge: Pfad einer Seite, Eintrag einer Quelle, Resolver. Hat die Seite eine
   Weiterleitung, folgt sie (außer für Redakteure). Weicht die Schreibweise von der kanonischen Adresse ab, folgt eine
   301.
7. Sonst die Weiterleitungen prüfen: zuerst die der Website, dann die für alle Websites.
8. Sonst die 404-Seite der Website, mit Eintrag im Protokoll.

## SEO

- **Titel-Vorlage je Website:** `{title} {sep} {site}`, außerdem `{parent}`, `{lang}` und `{domain}`. Der Zusatz kommt
  nur dazu, wenn der Titel dann höchstens 60 Zeichen hat. Die Startseite zeigt `{site}`.
- **Seitenkopf:**
  - Beschreibung, Robots mit `max-image-preview:large`, Canonical.
  - hreflang mit `x-default`, nur für indexierbare Seiten mit Selbstverweis und nur gegenseitig.
  - Open Graph und Twitter.
  - Link auf die Markdown-Fassung.
- **schema.org als verknüpfter @graph:**
  - `Organization` bzw. `LocalBusiness`: auf der Startseite vollständig, sonst als Verweis.
  - `WebSite`, `WebPage` mit `dateModified`, `datePublished`, `inLanguage` und `primaryImageOfPage`.
  - `BreadcrumbList`.
  - Quellen und AddOns ergänzen Knoten (Extension Point `PageMetaResolved`).
- **Sitemap je Host:** alle Adressen, deren Canonical auf diesem Host liegt, mit hreflang und Bildern. Ab 45.000
  Adressen wird sie in Teile aufgeteilt. Im Browser zeigt sie eine Tabelle (XSL).

## GEO

- **robots.txt je Website:**
  - Grundregeln, dazu eigene Zeilen (gefiltert, mit Warnung bei `Disallow: /`).
  - KI-Crawler: `allow` (Standard), `training` (nur Training-Bots sperren, Antwort-Bots bleiben) oder `all`.
  - Zeile für die Sitemap.
  - Gesperrte Website (Stage): `Disallow: /`, Linkvorschauen wahlweise erlaubt.
- **llms.txt je Website:**
  - Name, Beschreibung, Seiten mit Beschreibung, Einträge der Quellen (höchstens 50 je Quelle).
  - Ohne noindex-Seiten und ohne Seiten mit fremdem Canonical.
  - Optional `llms-full.txt` mit dem Text der Seiten.
- **Markdown-Fassung jeder Seite:** über `/seite.md` oder `Accept: text/markdown`, aus dem Inhaltsbereich
  (`<main>`) der fertig gerenderten Seite.
- **IndexNow (optional):** Schlüssel-Datei und Meldung geänderter Adressen beim Veröffentlichen, gebündelt per
  Cronjob. Nur für indexierbare Hauptdomains.

## Prüfung

`routes:check` und die Seite „Prüfung“ zeigen Fehler und Hinweise:

- Länge und Dopplungen von Titel und Beschreibung.
- Fehlende Beschreibung oder fehlendes Vorschaubild.
- Canonical auf eine fremde Domain.
- noindex-Seiten in der Sitemap.
- Ketten und Schleifen in Weiterleitungen.
- Domains ohne https, Websites ohne 404-Seite.
- Häufige 404-Adressen.

## Medien

Kurze Adressen für den Media Manager: `/media/{typ}/{datei}` statt `index.php?rex_media_type=…`. Die Adresse ist
abschaltbar.

## Rechte

| Recht | Darf |
|---|---|
| `routes[]` | Prüfung und 404-Protokoll sehen |
| `routes[seo]` | Seiten-Einstellungen (SEO) ändern |
| `routes[redirects]` | Weiterleitungen und Kurzlinks pflegen |
| `routes[sites]` | Websites, Domains und Einstellungen ändern |

Admins dürfen alles.

## Erweitern

| Weg | Wofür |
|---|---|
| `#[AsRoutesSite]` + `SiteDefinition` | Websites im Code |
| `#[AsRoutesSource]` + `RouteSource`/`TableSource` | Datensätze mit eigener Adresse (Sitemap, Meta, llms.txt) |
| `#[AsRoutesEndpoint('/pfad')]` | eigene Adressen vor den Seiten |
| `#[AsRoutesLinkScheme('name')]` + `LinkScheme` | eigene Link-Schemata |
| `Routes::resolver()` | dynamische Adressen ohne Speicherung |
| Extension Points (Klassen) | `RoutesRebuilt`, `SitemapEntries`, `RobotsTxt`, `LlmsTxt`, `ArticleMeta`, `PageMetaResolved`, `RedirectMatched`, `NotFound`, `PageAddressChanged`, `ShortlinkAdded` … |
