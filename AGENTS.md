# AGENTS.md – Regeln für Beiträge (Menschen und KI)

**klxm/routes** ergänzt yrewrite 3 um GEO (llms.txt, Markdown, KI-Crawler), Kurzlinks, Weiterleitungen mit Platzhaltern und 410,
404-Protokoll, IndexNow, Hinweise für Redakteure und eine Anmeldung für alle Domains. Verlangt `redaxo/core` ^6 und
`yakamara/yrewrite` ^3. Kein eigener Rewriter: Adressen, Domains, SEO-Felder und Sitemap bleiben bei yrewrite. Läuft ohne fluid; die
Oberfläche im Editor liegt in fluid_plus (`src/Routes/`).

## Aufbau

- `src/` (Namespace `Klxm\Routes\`): `Website` (einzige Stelle mit Wissen über yrewrite-Domains und -Seiten), `Settings`,
  `DomainSettings` (Formularfelder des Cores), `DomainDefinition` + `#[AsRoutesDomain]`, `Endpoints` (Ablauf einer Anfrage), `Llms`,
  `Markdown`, `Robots`, `AiCrawlers`, `IndexNow`, `Redirects`, `Shortlinks`, `Advice`, `Sso`, `LinkSchemes`.
- `src/ExtensionPoint/`, `src/Attribute/`, `pages/` (SEO & KI, Domains, Weiterleitungen, Hilfe), `lang/`, `docs/entwickler.md`.

## Regeln

- **Code vor Datenbank:** Alles muss sich per Klasse oder in `Project::configure()` festlegen lassen, das Backend ist
  optional. Was im Code steht, gilt vor der Datenbank und ist in Oberflächen nur lesbar.
- Anmeldung nur über Attribut-Klassen wie im Core (`#[AsModule]`); eigene Attribute tragen den AddOn-Namen
  (`#[AsRoutesDomain]`, `#[AsRoutesRedirects]` …). Neue Extension Points als Klasse in `src/ExtensionPoint/`.
- Texte nur über `lang/de_de.lang` und `lang/en_gb.lang` (beide pflegen). Backend und Hinweise in der Sprache des
  Profils, Website-Texte in der Sprache der Seite. **Konsole, robots.txt, llms.txt und Markdown englisch.**
- Code-Kommentare und Commit-Texte englisch (`fix: …`, `docs: …` oder ein kurzer Satz); `CHANGELOG.md`,
  `README.de.md` und `docs/` deutsch, `README.md` englisch – beide READMEs gleich halten.
- Backend nur mit Komponenten und Styles des Cores; alle KLXM-AddOns einheitlich aufgebaut.
- Redaktion arbeitet auf der Website (fluid), nicht im Backend: Funktionen für Redakteure (SEO-Hinweise, Adressen,
  Kurzlinks) als API anbieten, die Oberfläche baut fluid plus. Für Nutzer heißt es „Elemente“.
- Optionale Pakete (meta_extras, YForm-Tabellen) nur mit `class_exists`-Guard ansprechen.
- CSP: keine Inline-Skripte, keine `style`-Attribute im Frontend-HTML; jede Ausgabe mit `escape()`.
- Nichts nachbauen, was yrewrite kann. Kommt eine Funktion dort an, fällt sie hier weg.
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
- In einer REDAXO-Installation mit yrewrite: `robots.txt`, `llms.txt`, `/seite.md`, eine Weiterleitung und die Backend-Seiten ansehen.
- Tests: `tests/` (Namespace `Klxm\Routes\Tests\`) ist noch leer, eine `phpunit.dist.xml` fehlt. Kommen Tests dazu,
  dann nach dem Muster der anderen KLXM-AddOns: `REDAXO_BOOTSTRAP=/pfad/.tools/bootstrap.php vendor/bin/phpunit -c
  phpunit.dist.xml` (Integrationstests brauchen eine REDAXO-Installation).
- Eintrag in `CHANGELOG.md`; neue Möglichkeiten in `docs/entwickler.md` und beiden READMEs.
