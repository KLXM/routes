# routes für Entwickler

## Ablauf einer Anfrage

1. `RoutesAddon::boot()` → `Endpoints::boot()`: `robots.txt` übernimmt routes, `/seite.md` wird auf die Adresse der Seite umgesetzt
   – bevor yrewrite bei `PACKAGES_INCLUDED` auflöst.
2. `Endpoints::early()`: `robots.txt`, `llms.txt`, `llms-full.txt`, Schlüsseldatei von IndexNow, Anmeldung über Domains.
3. yrewrite löst die Adresse auf (Seite, eigene Weiterleitung oder 404).
4. `Endpoints::late()`: nur bei 404 – Weiterleitung oder Kurzlink suchen, sonst ins 404-Protokoll.
5. `OUTPUT_FILTER`: Markdown-Fassung aus der fertigen Seite (`[data-routes-markdown]`, `<main>`, `[role=main]`).

## API

| Klasse | Methoden |
|---|---|
| `Website` | `domain()`, `domains()`, `pages()`, `canonical()`, `absolute()`, `find()` – alles aus yrewrite |
| `Settings` | `of(Domain)`: Klasse › Backend › Standard |
| `Shortlinks` | `create()`, `forTarget()`, `find()`, `delete()`, `isFree()` |
| `Redirects` | `save()`, `match()`, `explain()`, `import()`, `export()` |
| `Advice` | `page($article)`, `site($domain)` |
| `Sso` | `enabled()`, `domains()`, `switchUrl()` |
| `Markdown` | `ofArticle()`, `fromHtml()` |

## Attribute

`#[AsRoutesDomain]` (Einstellungen einer Domain), `#[AsRoutesRedirects]` (Weiterleitungen), `#[AsRoutesLinkScheme]` (Link-Schema, wie
`redaxo://` und `media://`).

## Extension Points

`LlmsTxt` (Abschnitte, `domain`, `full`), `RobotsTxt` (fertiger Text, `domain`), `RedirectMatched`, `ShortlinkPath`, `ShortlinkAdded`,
`ShortlinkDeleted`. Datensätze in der `llms.txt` ergänzt ein AddOn über `LlmsTxt`.

## Rechte

`routes[]` (Bereich sehen), `routes[sites]` (Domains einstellen), `routes[redirects]` (Weiterleitungen und Kurzlinks).
