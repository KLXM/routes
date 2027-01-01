# Changelog

## 1.0.0-beta.18 – 2027-01-01

- **App & Icon ist jetzt ein eigenes AddOn:** [klxm/webapp](https://github.com/KLXM/webapp) liefert Favicon, App-Icons, Web-App-Manifest und Offline-Modus. routes konzentriert sich auf SEO, GEO, Adressen und Regeln. Entfallen: Reiter „App und Icon“, `Settings::app()`/`appLanguage()`/`saveApp()`/`saveAppLanguage()`, `DomainDefinition::app()`/`appLanguage()`, `AppSettings`, `AppLanguage`, `AppIcons`, `WebApp`, Extension Point `AppName`, Feld `Form\Color`.
- Backend: routes ist jetzt ein Bereich der Seite YRewrite (**YRewrite → Extras**) statt eines eigenen Eintrags im Hauptmenü. Die Adressen der Seiten lauten `yrewrite/routes/…` (vorher `routes/…`). Wer nur Rechte für routes hat, sieht auf der Seite YRewrite nur die Extras.
- Reiter klarer benannt, damit sie sich von yrewrite abheben: „Einstellungen je Domain“ (vorher „Domains“) und „Regeln & 404“ (vorher „Weiterleitungen“) mit einem Hinweis, was hier anders ist als in YRewrite → Weiterleitungen. Rechte heißen „YRewrite Extras: …“.
- README mit Titelbild, Funktionsliste und aktuellen Screenshots.

## 1.0.0-beta.17 – 2027-01-01

- **URL-Schema je Domain** (neue Seite „URL-Schema“ oder `DomainDefinition::scheme()`): Endung von Artikeln und Kategorien (`/`, `.html`, keine), Pfad (alle Kategorien, nur die eigene Kategorie, nur der Name), eigene Sprachkürzel (`en = english`), Kategorie zeigt ihren ersten Artikel (immer oder wenn der Startartikel leer ist), Schreibweise (ASCII oder Unicode, Ersetzungen wie `& = und`, Höchstlänge je Abschnitt). Die Vorschau zeigt alte und neue Adressen und doppelte Adressen; beim Speichern leiten alte Adressen mit 301 weiter (Herkunft „scheme“). Ohne Einstellungen bleibt alles wie in yrewrite. routes dekoriert dafür das Schema von yrewrite (`YRewrite::setScheme()`), ein eigenes Schema eines anderen AddOns bleibt für Domains ohne Einstellungen in Kraft.
- **App & Icon je Domain** (neue Seite „App und Icon“ oder `DomainDefinition::app()`): Favicon (`/favicon.ico`, `/favicon.svg` mit Farben für den Dunkelmodus), `/apple-touch-icon.png` und App-Icons (192, 512, maskierbar) aus Buchstaben oder einem Bild des Medienpools, Form, Akzentpunkt; theme-color hell und dunkel; Web-App-Manifest je Sprache (Name, Kurzname, Beschreibung je Sprache, Kurzbefehle); optional Offline-Modus mit Service Worker und Offline-Seite. Vorschau aller Icons im Backend. Angelehnt an die App-Icons von KLXM Studio.
- **Moderne SEO und GEO:** robots-Tag indexierbarer Seiten mit `max-image-preview:large`, `max-snippet:-1`, `max-video-preview:-1`; Sprachfassungen einer Seite in der `sitemap.xml` (hreflang mit x-default); Content-Signale (contentsignals.org) in der `robots.txt` aus der KI-Einstellung; Speculation Rules (Seiten vorausladen oder vorab anzeigen) per HTTP-Header ohne Inline-Skript; `/.well-known/security.txt` mit Kontakt. Alles je Domain unter „Domains“.
- Neuer Extension Point `AppName` (Name der Web-App), Feld `Klxm\Routes\Form\Color` (Farbwahl für Formulare des Cores).
- Kurzname der Web-App ohne eigene Angabe: Ein langer Name wird an einer Wortgrenze gekürzt statt mitten im Wort.

## 1.0.0-beta.16 – 2026-12-23

- An den REDAXO-Core angepasst (#6906, typisierte Extension Points für Start, Ausgabe und Sitzung): Markdown-Ausgabe, Endpunkte und Anmeldung über mehrere Domains hängen an `ResponseOutputFilter`, `AddonsBooted` und `SessionRegenerated`. **Verlangt** REDAXO-Core 6.x ab #6906.

## 1.0.0-beta.15 – 2026-12-23

- An den REDAXO-Core angepasst (#6892, typisierte Extension Points des Backend-Layouts): die Anmeldung über mehrere Domains (SSO) hängt an `BackendPageChecked`. **Verlangt** REDAXO-Core 6.x ab #6892.

## 1.0.0-beta.14 – 2026-12-08

- Hilfeseite: Titel nicht mehr doppelt escapt (Anpassung an REDAXO-Core #6854). Screenshots aus der README werden im Backend ausgelassen, statt als fehlende Bilder zu erscheinen.

## 1.0.0-beta.13 – 2026-11-30

- **routes ergänzt jetzt yrewrite** und ist kein eigener Rewriter mehr (verlangt `yakamara/yrewrite` ^3). Es bleiben: llms.txt, Markdown-Fassungen, KI-Crawler, Linkvorschau, Weiterleitungen mit Platzhaltern und 410, 404-Protokoll, Kurzlinks, IndexNow, „SEO & KI“ und eine Anmeldung für alle Domains.
- **Einstellungen je Domain** im Backend oder als Klasse (`#[AsRoutesDomain]`, ersetzt `#[AsRoutesSite]`).
- **Entfällt:** eigene Adressen und Endungen, Websites, SEO-Felder, Quellen für Datensätze, Sitemap, `#[AsRoutesEndpoint]` – das machen yrewrite, fluid oder ein Rewriter für Datensätze. Die alten Tabellen bleiben erhalten.
- routes läuft weiter ohne fluid.
- Fehler behoben: Regeln aus dem Code ohne `code` wurden verworfen.

## 1.0.0-beta.12 – 2026-11-30

- Navigation mit nav: Die Seitenbäume der anderen Websites werden je Website gemerkt, nicht einmal je Aufruf – falls ein Aufruf Navigationen für mehrere Websites baut.

## 1.0.0-beta.11 – 2026-11-30

- **Navigation je Website mit [nav](https://github.com/KLXM/nav):** Ist klxm/nav installiert, beginnt `new Nav()` beim Seitenbaum der aktuellen Website, und die Seitenbäume der anderen Websites fehlen im Menü – ohne eigenen Code. Eine einzelne Seite (Landingpage) hat keine Navigation. Bisher musste das Template das selbst erledigen (in fluid plus geschah es dort).

## 1.0.0-beta.10 – 2026-11-29

- **Seitenleiste „SEO & KI“ im Backend kompakter:** Kopf mit Punktzahl als Badge und kurzer Zusammenfassung („1 offen · 2 Tipps“); die Hinweise stehen zugeklappt in „Hinweise (n)“. Die Felder sind in aufklappbare Gruppen geteilt – „Suchmaschinen“ (Adresse, Titel, Beschreibung, Art der Seite), „Soziale Netzwerke“ (Bild), „Sichtbarkeit“, „Kanonisch & Weiterleitung“. Gruppen mit Inhalt sind offen. Alle Felder nutzen die volle Breite (Formular-Komponenten des Cores).
- **Linkauswahl mit Umschalter „Seite | Adresse“** (`Backend\LinkInput`) für kanonische Adresse, Weiterleitung der Seite und das Ziel neuer Weiterleitungen: „Seite“ öffnet die Linkmap des Cores, „Adresse“ nimmt `/pfad` oder `https://…` an. Gespeichert wird wie bisher `redaxo://ID` oder die Adresse; ohne JavaScript bleibt das freie Feld.
- Bild für soziale Netzwerke mit der Medienauswahl des Cores.
- Websites: Startpunkt und 404-Seite mit der Linkauswahl des Cores statt Artikel-ID.

## 1.0.0-beta.9 – 2026-11-29

- Anweisungen für KI-Assistenten: `AGENTS.md`, `CLAUDE.md` und die Skills `routes-quelle` (Adressen für Einträge einer Tabelle) und `routes-website` (weitere Website und Domains) unter `.claude/skills/`.
- `routes:rebuild` gibt englisch aus wie die übrige Konsole.

## 1.0.0-beta.8 – 2026-11-29

- `Router::localize($href, $languageId)`: Ein eingetippter Pfad wie `/news` wird zur Adresse derselben Seite in der Sprache der aktuellen Seite (`/en/news`). Das gilt für Seiten und Einträge von Quellen. Externe Adressen, unbekannte Pfade sowie Query und Anker bleiben, wie sie sind.

## 1.0.0-beta.7 – 2026-11-28

- **Sitemap im Browser als Tabelle, auch in Chrome:** Chrome wendet kein XSLT mehr an. Menschen im Browser bekommen deshalb direkt eine HTML-Tabelle (Adresse, Sprachen, Bilder, Änderung; `noindex`), Suchmaschinen und alle anderen weiter das XML. `?view=xml` zeigt das XML.

## 1.0.0-beta.6 – 2026-11-28

- Behoben: Abschnittstitel mit „&“ erschienen doppelt maskiert („SEO &amp; KI“).
- README: Die `.htaccess` des Composer-Projekts braucht die Rewrite-Zeilen; Screenshots; Hinweis „Kompatibel mit fluid“.

## 1.0.0-beta.5 – 2026-11-28

- **Umbenannt (Bruch):** Die Attribute tragen den Namen des AddOns, damit im Projektcode erkennbar ist, wem sie gehören, und nichts mit späteren Attributen des Cores kollidiert: `#[AsSite]` → `#[AsRoutesSite]`, `#[AsEndpoint]` → `#[AsRoutesEndpoint]`, `#[AsLinkScheme]` → `#[AsRoutesLinkScheme]`, `#[AsRedirects]` → `#[AsRoutesRedirects]`, `#[AsRouteSource]` → `#[AsRoutesSource]`. Eigene Klassen bitte anpassen (Attribut und `use`-Zeile).

## 1.0.0-beta.4 – 2026-11-28

- Lässt sich nicht zusammen mit yrewrite installieren (`conflict` in composer.json): Zwei Rewriter für dieselben Anfragen führen zu Weiterleitungsschleifen und 404. Umstieg: yrewrite entfernen, dann routes installieren.

## 1.0.0-beta.3 – 2026-11-27

- Deutsch und Englisch durchgehend: Hinweise für Redakteure, Prüfung, Backend-Seiten, SEO-Block, Fehlermeldungen. Konsole, robots.txt, llms.txt und Markdown auf Englisch.

## 1.0.0-beta.2 – 2026-11-27

- Sperren die Regeln der robots.txt die ganze Website (z. B. eigener Text), gilt sie überall als gesperrt: noindex im
  Seitenkopf, keine llms.txt, keine Meldung an IndexNow.
- Linkvorschauen bei gesperrter Website standardmäßig aus (`previews`), `Robots::previewRules()` und `Robots::blocksAll()`
  für eigene Regeln.

## 1.0.0-beta.1 – 2026-11-27

Erste Fassung, hervorgegangen aus dem Routing von fluid und neu gedacht:

- Websites und Domains (`#[AsSite]`, Hauptdomain auch je Sprache, Varianten, Aliase, https), Pfade je Website,
  Landing-Pages und Spiegel, 404-Seite je Website.
- Seiten-SEO (Titel, Beschreibung, Bild, noindex/nofollow, Canonical, Seite als Weiterleitung, Sitemap, Seitentyp),
  Titel-Vorlage je Website.
- Weiterleitungen mit 301/302/303/307/308/410, je Website, Ablaufdatum, Ketten aufgelöst, `#[AsRedirects]`, Test,
  CSV-Import/-Export, Kurzlinks, 404-Protokoll ohne Scans.
- Link-Schemata (`#[AsLinkScheme]`): `redaxo://`, `route://`, `media://`.
- Datensätze mit eigener Adresse: Bedingungen (`#[Where]`), Veröffentlichungsdatum/-zeitraum (`#[Published]`),
  Muster mit Relationen, Spalten je Sprache, Einhängepunkte (`#[Mount]`), Zusatzpfade, Profile im Backend.
- Adressen je Sprache (`SlugRules`: Unicode, Ersetzungen), flaches Schema, Kategorien überspringen.
- GEO: robots.txt mit KI-Crawler-Regeln, llms.txt/llms-full.txt, Markdown-Fassung jeder Seite, IndexNow.
- Seitenkopf: hreflang nur gegenseitig, Robots `max-image-preview:large`, schema.org-Graph, Markdown-Link.
- Sitemap je Host, kurze Media-Manager-Adressen, eine Anmeldung für alle Domains (Port von domain_sso).
- Hinweise für Redakteure (`Advice`), Prüfung (`routes:check`), Backend-Seiten und SEO-Block in der Artikel-Seitenleiste.
