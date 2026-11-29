# AGENTS.md – Regeln für Beiträge (Menschen und KI)

**klxm/routes** gibt REDAXO 6 feste Adressen, mehrere Websites mit eigenen Domains, Weiterleitungen, Kurzlinks,
Sitemap, robots.txt, llms.txt, Markdown-Fassungen, schema.org und IndexNow (SEO und GEO). Composer: `klxm/routes`,
verlangt PHP ^8.5 und `redaxo/core` ^6; schließt `yakamara/yrewrite` aus (`conflict`), schlägt `klxm/meta_extras` vor.
Läuft ohne fluid; `klxm/fluid` und `klxm/fluid_plus` setzen routes voraus und bauen ihre Oberflächen darauf auf.

## Aufbau

- `src/` (Namespace `Klxm\Routes\`):
  - `RoutesAddon` (Install, Backend-Seiten, Boot), `Router` (Ablauf einer Anfrage, Adressen erzeugen, Endpunkte
    `sitemap.xml`, `robots.txt`, `llms.txt`), `Routes` (gespeicherte Pfade von Seiten und Einträgen, Neuaufbau).
  - Websites: `Sites`, `Site`, `Domain`, `DomainRole`, `SiteSettings`, `SiteDefinition` + `#[AsRoutesSite]`.
  - Quellen: `RouteSource`, `TableSource`, `ProfileSource`, `Sources`, `RouteEntry`, `RouteMatch`.
  - Weiterleitungen und Kurzlinks: `Redirects`, `RedirectDefinition`, `Shortlinks`; Link-Schemata `LinkScheme`,
    `LinkSchemes`, `LinkScheme/*` (`redaxo://`, `route://`, `media://`).
  - SEO/GEO: `Seo/Head` (Seitenkopf), `Seo/StructuredData`, `Pages`/`PageSettings`, `Sitemap`, `Robots`,
    `AiCrawlers`, `Llms`, `Markdown`, `IndexNow`, `Advice` (Hinweise für Redakteure), `Check` (Prüfung für Admins).
  - Einstellungen des Projekts: `RoutingConfig`, `UrlFormat`, `SlugRules`, `Seo/HeadConfig`.
- `src/Attribute/`: `#[AsRoutesSource]`, `#[AsRoutesRedirects]`, `#[AsRoutesLinkScheme]`, `#[AsRoutesEndpoint]`
  und die Spalten-Attribute der Quellen (`FromTable`, `Where`, `Published`, `Join`, `Slug`, `Title`, `Description`,
  `Image`, `Modified`, `Noindex`, `Canonical`, `Author`, `Mount`, `SubPath`). `#[AsRoutesSite]` liegt in `src/`.
  Gefunden über die `ClassDiscovery` des Cores.
- `src/ExtensionPoint/`: Extension Points als Klassen (`RoutesRebuilt`, `PageMetaResolved`, `SitemapEntries`,
  `RobotsTxt`, `LlmsTxt`, `StructuredGraph`, `RedirectMatched`, `NotFound` …).
- `src/Console/`: `routes:rebuild` (`--source=key`), `routes:check` (Exit-Code 1 bei Fehlern).
- `src/Backend/SeoSidebar.php`, `pages/` (Prüfung, Websites & Domains, Weiterleitungen, Hilfe), `lang/`, `docs/`
  (`entwickler.md`, `konzept.md`, `arbeitsliste.md` intern, `screenshots/`). Die Seite „Hilfe“ zeigt README und docs.

## Regeln

- **Code vor Datenbank:** Alles muss sich per Klasse oder in `Project::configure()` festlegen lassen, das Backend ist
  optional. Was im Code steht, gilt vor der Datenbank und ist in Oberflächen nur lesbar.
- Anmeldung nur über Attribut-Klassen wie im Core (`#[AsModule]`); eigene Attribute tragen den AddOn-Namen
  (`#[AsRoutesSite]`, `#[AsRoutesSource]` …). Neue Extension Points als Klasse in `src/ExtensionPoint/`.
- Texte nur über `lang/de_de.lang` und `lang/en_gb.lang` (beide pflegen). Backend und Hinweise in der Sprache des
  Profils, Website-Texte in der Sprache der Seite. **Konsole, robots.txt, llms.txt und Markdown englisch.**
- Code-Kommentare und Commit-Texte englisch (`fix: …`, `docs: …` oder ein kurzer Satz); `CHANGELOG.md`,
  `README.de.md` und `docs/` deutsch, `README.md` englisch – beide READMEs gleich halten.
- Backend nur mit Komponenten und Styles des Cores; alle KLXM-AddOns einheitlich aufgebaut.
- Redaktion arbeitet auf der Website (fluid), nicht im Backend: Funktionen für Redakteure (SEO-Hinweise, Adressen,
  Kurzlinks) als API anbieten, die Oberfläche baut fluid plus. Für Nutzer heißt es „Elemente“.
- Optionale Pakete (meta_extras, YForm-Tabellen) nur mit `class_exists`-Guard ansprechen.
- CSP: keine Inline-Skripte, keine `style`-Attribute im Frontend-HTML; jede Ausgabe mit `escape()`.
- Adressen bleiben stabil: Geänderte Pfade erzeugen 301-Weiterleitungen ohne Ketten – nie stillschweigend ändern.
- Testdateien des Cores (`tests/`, `.tools/fixtures` von redaxo/core) nie ändern.
- Paketnamen nie umbenennen, veröffentlichte Tags nie verschieben; neue Version `1.0.0-beta.N`, Release auf GitHub
  mit Text aus `CHANGELOG.md`.
- README: Hinweis „Kompatibel mit fluid“ und Screenshots (`docs/screenshots/`); GitHub-Beschreibung beginnt mit
  „REDAXO 6 AddOn :: “.
- Keine Geheimnisse, Kundendaten oder echten Domains von Kunden in Code, Doku, Beispielen und Commits
  (Beispiele: `muster.de`, `example.org`).

## Prüfen vor dem Commit

- `php -l` auf geänderte PHP-Dateien; Stil: `composer install`, dann `vendor/bin/php-cs-fixer fix`
  (`.php-cs-fixer.dist.php`, Regeln von REDAXO 6).
- In einer REDAXO-Installation mit routes: `bin/console routes:rebuild` und `bin/console routes:check` ohne neue
  Fehler; betroffene Adressen, `sitemap.xml`, `robots.txt`, `llms.txt` und `/seite.md` im Browser ansehen.
- Tests: `tests/` (Namespace `Klxm\Routes\Tests\`) ist noch leer, eine `phpunit.dist.xml` fehlt. Kommen Tests dazu,
  dann nach dem Muster der anderen KLXM-AddOns: `REDAXO_BOOTSTRAP=/pfad/.tools/bootstrap.php vendor/bin/phpunit -c
  phpunit.dist.xml` (Integrationstests brauchen eine REDAXO-Installation).
- Eintrag in `CHANGELOG.md`; neue Möglichkeiten in `docs/entwickler.md` und beiden READMEs.
