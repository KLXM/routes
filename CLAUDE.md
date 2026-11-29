@AGENTS.md

# klxm/routes – Orientierung für Claude Code

- Einstieg: `src/Router.php` (Docblock oben: Ablauf einer Anfrage und alle Erweiterungspunkte), `src/Routes.php`
  (gespeicherte Pfade, `rebuild()`, `rebuildSource()`), `src/Sites.php` (Websites aus Datenbank und Code).
- Doku: `docs/entwickler.md` (alles im Code: `RoutingConfig`, `#[AsRoutesSite]`, Quellen, Weiterleitungen,
  Link-Schemata, Endpunkte, Seitenkopf, Extension Points), `docs/konzept.md` (Modell, Reihenfolge im Router, GEO,
  Prüfung), README.de.md (Funktionen, Webserver, yrewrite).
- Beispiele zum Abschauen: Docblocks von `src/TableSource.php`, `src/RouteSource.php`, `src/AsRoutesSite.php`,
  `src/Attribute/Where.php`; Ausgabe für KI-Assistenten in `src/Llms.php`, `src/Markdown.php`, `src/AiCrawlers.php`.
- Projekt-Einstellungen gehören in `Project::configure()` (`Router::$config`, `Head::$config`), Klassen des Projekts
  in dessen `src/` (Namespace `Project\`); die `ClassDiscovery` des Cores findet sie.
- Lokale Testinstallation: ein REDAXO 6 (Composer-Projekt oder Entwicklungs-Repo des Cores), routes per
  Composer-Pfad-Repository einbinden, `bin/console migrate`. Neue Attribut-Klassen erst nach
  `bin/console cache:clear` sichtbar, geänderte Quellen nach `bin/console routes:rebuild`.
- Der Webserver muss unbekannte Pfade an `public/index.php` geben (README, Abschnitt „Webserver“); echte Dateien
  `robots.txt`, `sitemap.xml`, `llms.txt` in `public/` verdecken die von routes.
- yrewrite darf nicht gleichzeitig installiert sein (`conflict` in composer.json).
- Skills: `routes-quelle` (Datensätze einer Tabelle mit eigener Adresse), `routes-website` (weitere Website oder
  Domain im Code).
