# routes für Entwickler

## Ablauf einer Anfrage

1. `RoutesAddon::boot()` → `Endpoints::boot()`: `robots.txt` übernimmt routes, `/seite.md` wird auf die Adresse der Seite umgesetzt
   – bevor yrewrite bei `PACKAGES_INCLUDED` auflöst.
2. `Endpoints::early()`: `robots.txt`, `llms.txt`, `llms-full.txt`, Schlüsseldatei von IndexNow, Anmeldung über Domains,
   Favicon und App-Icons (`WebApp::PATHS`: `/favicon.ico`, `/favicon.svg`, `/apple-touch-icon.png`, `/icon-*.png`,
   `/manifest.webmanifest`, `/sw.js`, `/offline.html`), `/speculationrules.json`, `/.well-known/security.txt`.
3. yrewrite löst die Adresse auf (Seite, eigene Weiterleitung oder 404).
4. `Endpoints::late()`: nur bei 404 – Weiterleitung oder Kurzlink suchen, sonst ins 404-Protokoll.
5. `OUTPUT_FILTER`: Markdown-Fassung aus der fertigen Seite (`[data-routes-markdown]`, `<main>`, `[role=main]`).

## API

| Klasse | Methoden |
|---|---|
| `Website` | `domain()`, `domains()`, `pages()`, `canonical()`, `absolute()`, `find()` – alles aus yrewrite |
| `Settings` | `of(Domain)`, `scheme($name)`, `app($name)`, `appLanguage($name, $languageId)`: Klasse › Backend › Standard; `fixed($name, $section)` |
| `RoutesScheme` | URL-Schema je Domain, dekoriert das Schema von yrewrite (`YRewrite::setScheme()` in `boot()`); Domains ohne Einstellungen gehen an das vorige Schema |
| `SchemeChange` | `preview($domain, $settings)` (alte/neue Adresse, Kollisionen), `apply()` (speichern, Adressen neu, 301 mit Herkunft `scheme`) |
| `AppIcons` | `file()`, `preview()`, `render()`, `svg()`, `problem()` – Icons je Domain und Version unter `data/addons/routes/icons/` |
| `WebApp` | `tags()`, `manifest()`, `serviceWorker()`, `name()`, `shortName()` |
| `ModernSeo` | robots-Tag mit großen Vorschauen, Sitemap mit Sprachfassungen (`YREWRITE_DOMAIN_SITEMAP`), Content-Signale, Speculation Rules, security.txt |
| `Shortlinks` | `create()`, `forTarget()`, `find()`, `delete()`, `isFree()` |
| `Redirects` | `save()`, `match()`, `explain()`, `import()`, `export()` |
| `Advice` | `page($article)`, `site($domain)` |
| `Sso` | `enabled()`, `domains()`, `switchUrl()` |
| `Markdown` | `ofArticle()`, `fromHtml()` |

## Attribute

`#[AsRoutesDomain]` (Einstellungen einer Domain; Klasse `DomainDefinition` mit `settings()`, optional `scheme()`, `app()`,
`appLanguage()`), `#[AsRoutesRedirects]` (Weiterleitungen), `#[AsRoutesLinkScheme]` (Link-Schema, wie
`redaxo://` und `media://`).

## Extension Points

`LlmsTxt` (Abschnitte, `domain`, `full`), `RobotsTxt` (fertiger Text, `domain`), `RedirectMatched`, `ShortlinkPath`, `ShortlinkAdded`,
`ShortlinkDeleted`, `AppName` (Name der Web-App, z. B. der Name der Website aus fluid; `set`: in routes eingetragen). Datensätze in der `llms.txt` ergänzt ein AddOn über `LlmsTxt`.

## Rechte

`routes[]` (Bereich sehen), `routes[sites]` (Domains einstellen), `routes[redirects]` (Weiterleitungen und Kurzlinks).
