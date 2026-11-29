---
name: routes-quelle
description: Datensätze einer Tabelle (News, Termine, Produkte, YForm-Tabellen) bekommen mit routes eigene Adressen unter einer Seite, samt Sitemap, llms.txt, Canonical und Seitenkopf. Verwenden, wenn ein Projekt Detailseiten für Einträge braucht oder das URL-AddOn ersetzt werden soll.
---

# Adressen für Einträge einer Tabelle (Quelle)

Eine Quelle liefert Einträge, die unter einer Seite eine eigene Adresse bekommen (`/aktuelles/sommerfest`). routes
speichert die Pfade, macht sie eindeutig, legt bei geänderter Adresse eine 301 an und nimmt die Einträge in Sitemap,
llms.txt und hreflang auf. Für Tabellen genügen Attribute (`TableSource`), sonst `RouteSource::entries()` selbst
schreiben.

## Schritte

1. **Seite für die Detailansicht wählen** (Artikel-ID, z. B. 12). Diese Seite zeigt den Eintrag; ihr Pfad ist der
   Anfang der Adresse.
2. **Klasse im Projekt anlegen**, z. B. `src/Routes/NewsRoutes.php` (Namespace `Project\`), oder im eigenen AddOn:

```php
<?php

namespace Project\Routes;

use Klxm\Routes\Attribute\AsRoutesSource;
use Klxm\Routes\Attribute\Description;
use Klxm\Routes\Attribute\FromTable;
use Klxm\Routes\Attribute\Image;
use Klxm\Routes\Attribute\Slug;
use Klxm\Routes\Attribute\Title;
use Klxm\Routes\Attribute\Where;
use Klxm\Routes\TableSource;

#[AsRoutesSource('news', label: 'News')]
#[FromTable('rex_yf_news', page: 12, param: 'news_id')]
#[Where('online', 1)]
#[Slug('title', withId: true)]
#[Title('title')]
#[Description('teaser')]
#[Image('image')]
final class NewsRoutes extends TableSource {}
```

   Weitere Attribute (alle in `src/Attribute/`, Übersicht in `docs/entwickler.md` → „Datensätze mit eigener Adresse“):
   - `#[Where('status', 1)]`, `#[Where('category_id', 'NOT IN', [7, 8])]`, `#[Where('event_end', '>=', '{today}')]` –
     wiederholbar, Platzhalter `{now} {today} {lang} {lang_code}`.
   - `#[Published(from: 'publish_date', until: 'publish_until')]` – bei jeder Anfrage geprüft, davor und danach 404.
   - `#[Join('category', table: 'rex_news_category', on: 'category_id')]` + `#[Slug(pattern: '{category.name}/{title}')]`.
   - Spalten je Sprache: `#[Title('seo_title_{lang}')]` (`{lang}` = Sprachcode, `{clang}` = ID); JSON-Felder je
     Sprache (yform_lang_fields) werden erkannt.
   - `#[Mount(40, segment: 'news')]` weitere Seite (Canonical bleibt beim ersten), `#[SubPath('ical', ['format' => 'ics'])]`,
     `#[Noindex('noindex')]`, `#[Canonical('canonical_url')]`, `#[Author('author')]`, `#[Modified('updated')]`
     (Spalte mit dem Änderungsdatum, für `lastmod` der Sitemap – YForm legt keine von selbst an).
3. **Sprachen:** Ohne `language:` gilt jeder Datensatz in allen Sprachen. Mit `language: 'clang_id'` (Spalte mit ID
   oder Code wie `de`) bekommt ein Datensatz nur eine Adresse in seiner Sprache – **ein leerer Wert ergibt gar keine
   Adresse**. Für Tabellen mit „leer = alle Sprachen“ `language` weglassen und per `#[Where]` filtern.
4. **Detailseite ausgeben:** Die Seite bekommt die ID als Parameter (`param`, hier `news_id`) in Request und `$_GET`:

```php
use Klxm\Routes\Router;
use Redaxo\Core\Http\Request;

$id = Request::get('news_id', 'int', 0);      // oder Router::current()?->entry?->id
$link = Router::urlFor('news', $id);           // Adresse eines Eintrags, z. B. in der Liste
```

   Titel, Beschreibung, Bild, Canonical und hreflang setzt routes im Seitenkopf (`Head::render()`) selbst.
5. **Adressen aktuell halten:** routes baut die Pfade beim Neuaufbau, nicht bei jeder Anfrage. Nach dem Speichern
   eines Datensatzes `Routes::rebuildSource('news')` aufrufen (oder `Routes::put($entry)` / `Routes::remove('news', $id)`).
   Bei einer YForm-Tabelle in deren Klasse:

```php
use Klxm\Routes\Routes;
use Yakamara\YForm\Data\Record;

public function afterSave(Record $record, bool $isNew): void
{
    if (class_exists(Routes::class)) {
        Routes::rebuildSource('news');
    }
}
// afterDelete(Record $record) genauso
```

   Bedingungen mit `{today}`/`{now}` brauchen zusätzlich einen täglichen Cronjob `bin/console routes:rebuild`;
   `#[Published]` braucht ihn nicht.

## Ohne Tabelle oder ohne Code

- Eigene Daten (API, Dateien): von `RouteSource` erben und `entries()` schreiben, je Sprache ein
  `new RouteEntry('events', (string) $id, $languageId, articleId: 7, slug: $title, params: ['event' => $id])`
  (Beispiel im Docblock von `src/RouteSource.php`).
- Ohne Code: als Profil im Backend bzw. `ProfileSource::store('news', 'News', [...])` mit den Schlüsseln von
  `TableConfig::fromArray()`. Eine Klasse mit derselben Kennung geht vor.

## Prüfen

```bash
bin/console cache:clear                      # neue Attribut-Klasse finden
bin/console routes:rebuild --source=news     # meldet die Anzahl der Adressen
bin/console routes:check                     # Exit-Code 1 bei Fehlern
```

Dann eine Adresse im Browser öffnen, eine andere Schreibweise testen (301 auf die kanonische), `sitemap.xml` und
`llms.txt` auf die Einträge prüfen. Kennung (`news`) nachträglich nicht ändern – sie steckt in `route://news/ID`-Links.
