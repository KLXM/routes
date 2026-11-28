# Arbeitsliste (intern, bis 1.0)

Wünsche von Thomas, 27.11.2026: Mankos gegenüber YRewrite beheben, Code-Stil treu, erweiterbar, Konzepte anderer CMS
übernehmen, „state of the art SEO und GEO“, neu gedacht als eigenständiges AddOn **klxm/routes**. Alles muss
auch per Klasse konfigurierbar sein, das Backend ist optional. Das URL-AddOn „in seine Schranken verweisen“.

## Kern
- [x] Modell Site/Domain/SiteSettings, `#[AsRoutesSite]`, Sites (DB + Code)
- [x] Routes je Website (Pfade relativ zum Startpunkt)
- [x] Router neu (Alias, https, Sprache je Domain, Spiegel-Website, 404 je Website, `.md`)
- [x] Link-Schemata `#[AsRoutesLinkScheme]` (redaxo, route, media)
- [x] Pages (SEO je Seite: Titel, Beschreibung, Bild, Robots, Canonical, Weiterleitung, Sitemap, Seitentyp)
- [x] Redirects: Website, Codes 301/302/303/307/308/410, Keep-Query, Ketten auflösen, Schleifen ablehnen, `#[AsRoutesRedirects]`, Test, CSV
- [x] Shortlinks je Website
- [x] Sitemap je Host, Robots je Website (KI-Crawler, gesperrt, Vorschau), Llms (llms.txt, llms-full.txt)
- [x] Head: Titel-Vorlage, Robots `max-image-preview:large`, hreflang nur bei Selbst-Canonical, Markdown-Link, @graph (Organization, WebSite, WebPage, BreadcrumbList)
- [x] Markdown-Fassung (Output-Filter, `<main>` → Markdown), `Accept: text/markdown`
- [x] Schema/Install (Tabellen rex_routes_*), RoutesAddon, Rechte routes[seo|redirects|sites]
- [x] Kurze Media-Manager-Adressen `/media/{typ}/{datei}`
- [x] IndexNow (Schlüssel, Warteschlange, Cronjob, Befehl)
- [x] Prüfung (`routes:check`, Seite)

## Quellen („URL-AddOn in seine Schranken verweisen“)
Bedingungen je Tabelle, per Klasse **und** als Profil im Backend:
- [x] `#[Where('status', 1)]` (mehrfach, Operatoren, Platzhalter {now} {today} {lang} {site})
- [x] `#[Published(from:, until:)]` Veröffentlichungsdatum/-zeitraum, zur Laufzeit geprüft (valid_from/valid_until im Eintrag)
- [x] Adress-Muster mit Relationen `#[Join]`, `{category.name}/{title}-{id}`, Spalten je Sprache `title_{lang}`
- [x] Seite je Datensatz (Spalte), Website je Datensatz
- [x] Zusatzpfade `#[SubPath('ical', param: 'format')]` (`Routes::findSubPath`)
- [x] noindex-, Canonical-, Sitemap-Spalte; Meta-Spalten
- [x] Profile im Backend (Tabelle rex_routes_profile → ProfileSource)
- [ ] Aus FOR virtual_urls: mehrere Einhängepunkte je Tabelle `#[Mount(page:, site:, segment:)]` (Canonical → erster), Modus ohne Speicherung (Lookup per Slug-Spalte, für sehr große Tabellen), mehrsprachige JSON-Felder (yform_lang_fields), Slug-Feldtyp/Generator. Bewusst nicht: Trigger beliebig im Pfad (Duplicate Content).

## Aus yrewrite_scheme (Thomas: „checke auch yrewrite_scheme“)
- [x] SlugRules je Sprache: Unicode-Adressen (ru, zh …), Ersetzungen (& → und/and, + → plus)
- [x] Flaches Schema je Website (`flat`)
- [x] Kategorien überspringen (`skipCategories` 1 = leerer Startartikel, 2 = immer) in Routes::rebuild/Router::url

## Domains / Anmeldung
- [x] SSO über alle Domains (Port von FOR domain_sso aus ~/redaxo_instances/wellings/project/src/addons/domain_sso: Einmal-Tickets, Kette über Top-Level-Redirects, Logout überall)
- [x] Öffentliche API für alle AddOns (Thomas: „andere addons sollen es auch nutzen können“): `Sso::domains()` (Domains mit angemeldet-Status, Website-/Backend-Link), `Sso::url()`, Extension Point; Nutzer: fluid, quickbar, info_center …
- [x] fluid: Domain-Wechsler (Websites/Domains, „angemeldet“-Punkt), Bearbeiten auf jeder Domain

## Backend (optional)
- [x] Websites & Domains, Weiterleitungen (+404, Import/Export, Test), Prüfung, Einstellungen, Hilfe
- [x] Seitenleiste beim Artikel (ContentPageSidebar): SEO-Felder und Adresse

## fluid umstellen
- [x] fluid verlangt klxm/routes, src/Routing entfernen, 44 Dateien anpassen (Router::landing → Router::site …)
- [x] Migration rex_fluid_route/route_entry/domain/redirect/404/page → rex_routes_* (Demo-Server!)
- [x] fluid-Oberfläche (Domains, Weiterleitungen, Seiteneinstellungen) auf routes-API

## Abschluss
- [ ] Tests (PHPUnit: Redirects::pick, Sites::splitLanguage/prefix, Bedingungen), PHPStan 6, php-cs-fixer
- [x] README de/en, docs, GitHub KLXM/routes („REDAXO 6 AddOn :: …“), Beta-Tag, Demo

## Stand 27.11.2026, 23 Uhr
- Veröffentlicht: KLXM/routes 1.0.0-beta.2, fluid 1.0.0-beta.18, live auf fluid.klxm.de (Migration gelaufen, 80/80 Adressen).
- Neu dazu: Advice (Hinweise für Redakteure, fluid „SEO & KI“), Domains für ausgewählte Sprachen, Webserver-Doku.
- Offen:
  - PHPUnit-Tests (Redirects::pick, Sites::primary/prefix/splitLanguage, SlugRules, TableSource-Bedingungen)
  - Backend-Seiten im Browser prüfen (nur ohne Login getestet: Syntax/APIs)
  - SSO mit echtem Login über zwei Domains testen (Tickets per Skript geprüft)
  - PHPStan-Typangaben (no value type …) nachziehen
  - Profile-Oberfläche im Backend (ProfileSource::store gibt es, Formular fehlt)
  - fluid: alte Tabellen rex_fluid_route* in einer späteren Version entfernen

## Gefunden 28.11.

- ✓ (beta.7) **Sitemap im Browser:** Chrome unterstützt kein XSLT mehr. Die Sitemap erscheint dort als rohes XML statt als
  Tabelle. Vorschlag: Fragt ein Browser nach HTML (`Accept: text/html`, kein Crawler), liefert routes direkt eine
  HTML-Tabelle aus. Suchmaschinen bekommen weiter XML.
- **Rewrite-Regeln:** Die `.htaccess` des Composer-Projekts `redaxo/project` hat keine. `routes:check` sollte erkennen,
  dass Unterseiten 404 liefern (Probe-Anfrage), und auf die Zeilen in der README hinweisen.
- Behoben: Titel der Seitenleiste „SEO &amp; KI“ war doppelt maskiert.
