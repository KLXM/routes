# Arbeitsliste (intern, bis 1.0)

Wünsche von Thomas, 27.11.2026: Mankos gegenüber YRewrite beheben, Code-Stil treu, erweiterbar, Konzepte anderer CMS
übernehmen, „state of the art SEO und GEO“, neu gedacht als eigenständiges AddOn **klxm/routes**. Alles muss
auch per Klasse konfigurierbar sein, das Backend ist optional. Das URL-AddOn „in seine Schranken verweisen“.

## Kern
- [x] Modell Site/Domain/SiteSettings, `#[AsSite]`, Sites (DB + Code)
- [x] Routes je Website (Pfade relativ zum Startpunkt)
- [x] Router neu (Alias, https, Sprache je Domain, Spiegel-Website, 404 je Website, `.md`)
- [x] Link-Schemata `#[AsLinkScheme]` (redaxo, route, media)
- [x] Pages (SEO je Seite: Titel, Beschreibung, Bild, Robots, Canonical, Weiterleitung, Sitemap, Seitentyp)
- [x] Redirects: Website, Codes 301/302/303/307/308/410, Keep-Query, Ketten auflösen, Schleifen ablehnen, `#[AsRedirects]`, Test, CSV
- [x] Shortlinks je Website
- [ ] Sitemap je Host, Robots je Website (KI-Crawler, gesperrt, Vorschau), Llms (llms.txt, llms-full.txt)
- [ ] Head: Titel-Vorlage, Robots `max-image-preview:large`, hreflang nur bei Selbst-Canonical, Markdown-Link, @graph (Organization, WebSite, WebPage, BreadcrumbList)
- [ ] Markdown-Fassung (Output-Filter, `<main>` → Markdown), `Accept: text/markdown`
- [ ] Schema/Install (Tabellen rex_routes_*), RoutesAddon, Rechte routes[seo|redirects|sites]
- [ ] Kurze Media-Manager-Adressen `/media/{typ}/{datei}`
- [ ] IndexNow (Schlüssel, Warteschlange, Cronjob, Befehl)
- [ ] Prüfung (`routes:check`, Seite)

## Quellen („URL-AddOn in seine Schranken verweisen“)
Bedingungen je Tabelle, per Klasse **und** als Profil im Backend:
- [ ] `#[Where('status', 1)]` (mehrfach, Operatoren, Platzhalter {now} {today} {lang} {site})
- [ ] `#[Published(from:, until:)]` Veröffentlichungsdatum/-zeitraum, zur Laufzeit geprüft (valid_from/valid_until im Eintrag)
- [ ] Adress-Muster mit Relationen `#[Join]`, `{category.name}/{title}-{id}`, Spalten je Sprache `title_{lang}`
- [ ] Seite je Datensatz (Spalte), Website je Datensatz
- [ ] Zusatzpfade `#[SubPath('ical', param: 'format')]` (`Routes::findSubPath`)
- [ ] noindex-, Canonical-, Sitemap-Spalte; Meta-Spalten
- [ ] Profile im Backend (Tabelle rex_routes_profile → ProfileSource)
- [ ] Aus FOR virtual_urls: mehrere Einhängepunkte je Tabelle `#[Mount(page:, site:, segment:)]` (Canonical → erster), Modus ohne Speicherung (Lookup per Slug-Spalte, für sehr große Tabellen), mehrsprachige JSON-Felder (yform_lang_fields), Slug-Feldtyp/Generator. Bewusst nicht: Trigger beliebig im Pfad (Duplicate Content).

## Aus yrewrite_scheme (Thomas: „checke auch yrewrite_scheme“)
- [x] SlugRules je Sprache: Unicode-Adressen (ru, zh …), Ersetzungen (& → und/and, + → plus)
- [x] Flaches Schema je Website (`flat`)
- [ ] Kategorien überspringen (`skipCategories` 1 = leerer Startartikel, 2 = immer) in Routes::rebuild/Router::url

## Domains / Anmeldung
- [ ] SSO über alle Domains (Port von FOR domain_sso aus ~/redaxo_instances/wellings/project/src/addons/domain_sso: Einmal-Tickets, Kette über Top-Level-Redirects, Logout überall)
- [ ] Öffentliche API für alle AddOns (Thomas: „andere addons sollen es auch nutzen können“): `Sso::domains()` (Domains mit angemeldet-Status, Website-/Backend-Link), `Sso::url()`, Extension Point; Nutzer: fluid, quickbar, info_center …
- [ ] fluid: Domain-Wechsler (Websites/Domains, „angemeldet“-Punkt), Bearbeiten auf jeder Domain

## Backend (optional)
- [ ] Websites & Domains, Weiterleitungen (+404, Import/Export, Test), Prüfung, Einstellungen, Hilfe
- [ ] Seitenleiste beim Artikel (ContentPageSidebar): SEO-Felder und Adresse

## fluid umstellen
- [ ] fluid verlangt klxm/routes, src/Routing entfernen, 44 Dateien anpassen (Router::landing → Router::site …)
- [ ] Migration rex_fluid_route/route_entry/domain/redirect/404/page → rex_routes_* (Demo-Server!)
- [ ] fluid-Oberfläche (Domains, Weiterleitungen, Seiteneinstellungen) auf routes-API

## Abschluss
- [ ] Tests (PHPUnit: Redirects::pick, Sites::splitLanguage/prefix, Bedingungen), PHPStan 6, php-cs-fixer
- [ ] README de/en, docs, GitHub KLXM/routes („REDAXO 6 AddOn :: …“), Beta-Tag, Demo
