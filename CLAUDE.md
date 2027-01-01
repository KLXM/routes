@AGENTS.md

# klxm/routes – Orientierung für Claude Code

- routes ergänzt yrewrite 3, es ersetzt es nicht: Adressen, Domains, SEO-Felder, Sitemap und einfache Weiterleitungen
  bleiben bei yrewrite. Favicon, App-Icons und Web-App liefert klxm/webapp.
- Einstieg: `src/RoutesAddon.php` (Hooks), `src/Endpoints.php` (Ablauf einer Anfrage: `robots.txt`, `llms.txt`,
  `.md`, Anmeldung, 404 → Regeln und Kurzlinks), `src/Website.php` (einzige Stelle mit Wissen über yrewrite-Domains).
- Doku: `docs/entwickler.md` (Ablauf, API, Attribute, Extension Points, Rechte), README.de.md (Funktionen, Screenshots).
- Einstellungen je Domain: `Settings::of(Domain)` – Klasse (`#[AsRoutesDomain]` + `DomainDefinition`) vor Backend vor
  Standard. URL-Schema: `RoutesScheme` dekoriert das Schema von yrewrite, `SchemeChange` legt beim Umstellen 301 an.
- Backend: keine eigene Hauptseite. `src/Backend/Pages.php` hängt „Extras“ an die Seite YRewrite
  (`yrewrite/routes/<reiter>`, Reiter in `pages/`), `Pages::key()` liefert den vollen Schlüssel.
- Lokale Testinstallation: REDAXO 6 mit yrewrite, routes per Composer-Pfad-Repository, `bin/console migrate`.
  Neue Attribut-Klassen erst nach `bin/console cache:clear` sichtbar.
- Skill: `routes-domain` (Einstellungen, URL-Schema und Weiterleitungen einer Domain im Code).
