# Für Entwickler

Alles in routes lässt sich im Code festlegen. Das Backend und Oberflächen wie fluid sind optional. Was im Code steht,
gilt vor der Datenbank und ist in den Oberflächen nur lesbar.

## Einstellungen des Projekts

```php
// Project::configure()
use Klxm\Routes\Router;
use Klxm\Routes\RoutingConfig;
use Klxm\Routes\SlugRules;
use Klxm\Routes\UrlFormat;
use Klxm\Routes\Seo\Head;
use Klxm\Routes\Seo\HeadConfig;
use Klxm\Routes\Seo\HeadTag;

Router::$config = new RoutingConfig(
    format: UrlFormat::html(),        // none() · slash() · html() · mixed() · suffix('.htm')
    cache: true,                      // Adressen als PHP-Datei (OPcache)
    redirectBy: 'REDAXO',             // Header X-Redirect-By
    mediaUrls: true,                  // /media/{typ}/{datei} für den Media Manager
    sso: true,                        // eine Anmeldung für alle Domains
    slugs: new SlugRules([
        'de' => ['replace' => ['&' => 'und']],
        'ru' => ['unicode' => true],  // мне-нравится-редакс statt Transliteration
    ]),
);
Head::$config = new HeadConfig(
    siteName: 'Muster GmbH',
    tags: [HeadTag::meta('theme-color', '#0a5')],
    structuredData: true,             // schema.org-Graph auf jeder Seite
);
```

## Websites und Domains

```php
use Klxm\Routes\AsRoutesSite;
use Klxm\Routes\SiteDefinition;

#[AsRoutesSite('main', 'Muster GmbH')]
final class MainSite extends SiteDefinition
{
    public function config(): array
    {
        return [
            'notfound' => 99,
            'domains' => [
                'www.muster.de' => ['https' => true],
                'muster.de' => ['role' => 'alias'],
                'www.muster.com' => ['languages' => [2], 'https' => true],      // nur Englisch, ohne Präfix
                'www.muster.ch' => ['languages' => [1, 3], 'https' => true],    // Deutsch ohne Präfix, Französisch unter /fr
                'muster.localhost' => ['role' => 'variant'],               // lokal
            ],
            'settings' => [
                'title' => '{title} {sep} {site}',
                'description' => 'Wir bauen …',
                'ai' => 'training',               // allow · training · all
                'organization' => ['type' => 'LocalBusiness', 'name' => 'Muster GmbH', 'logo' => 'logo.svg',
                    'sameAs' => ['https://www.linkedin.com/company/muster'], 'address' => ['streetAddress' => '…', 'postalCode' => '…', 'addressLocality' => '…']],
            ],
        ];
    }
}

#[AsRoutesSite('shop', 'Shop')]
final class ShopSite extends SiteDefinition
{
    public function config(): array
    {
        return ['root' => 42, 'languages' => [1], 'domains' => ['shop.muster.de' => ['https' => true]]];
    }
}
```

| Schlüssel | Bedeutung |
|---|---|
| `root` | Startpunkt im Seitenbaum (die Haupt-Website `main` hat keinen) |
| `single` | nur der Startpunkt selbst (Landing-Page) |
| `mirror` | spiegelt Seiten der Haupt-Website, kanonisch bleibt die Haupt-Website |
| `notfound` | eigene 404-Seite |
| `languages` | Sprach-IDs, die erste ohne Präfix |
| `domains` | Host => `role` (`primary`, `variant`, `alias`), `languages` (Sprachen der Domain, die erste ohne Präfix; leer = alle), `https` |
| `settings` | siehe `SiteSettings`: `title`, `separator`, `titleMax`, `robots`, `ai`, `locked`, `previews`, `llms`, `llmsFull`, `markdown`, `description`, `organization`, `indexNow`, `prefixes`, `flat`, `skipCategories` |

Eine Sprache gehört zur Domain, die genau sie hat, sonst zu der, deren erste Sprache sie ist, dann zu der, die sie
auflistet, und zuletzt zur Domain für alle Sprachen. Ruft jemand eine Sprache auf einer Domain auf, die nicht für sie
zuständig ist, leitet routes per 301 dorthin. hreflang verweist über die Domains hinweg.

Eine Website übernimmt ihre Seiten erst, wenn sie eine Domain hat. Ändert sich dadurch eine Adresse, entsteht
automatisch eine 301-Weiterleitung.

Für eigene Oberflächen gibt es diese Aufrufe: `Sites::all()`, `Sites::get()`, `Sites::save()`, `Sites::saveDomain()`,
`Sites::delete()`, `Sites::deleteDomain()`. Zur Laufzeit liefern `Router::site()`, `Router::domain()`,
`Router::home($site)`, `Router::prefix($lang)` und `Router::splitLanguage($path)` den aktuellen Zusammenhang.

## Adressen erzeugen

```php
Router::url($articleId, $languageId, ['seite' => 2]);   // relativ, auf anderer Domain absolut
Router::canonical($articleId, $languageId);             // absolut, kanonisch
Router::urlFor('news', $id, $languageId);               // Eintrag einer Quelle
Router::alternates($article);                           // Sprachversionen für den Sprachwechsel
Router::markdownUrl($url);                              // /seite.md
```

`Url::article()` und `$article->getUrl()` des Cores liefern dieselben Adressen.

## Datensätze mit eigener Adresse (Quellen)

```php
use Klxm\Routes\Attribute\{AsRoutesSource, FromTable, Where, Published, Join, Slug, Title, Description, Image, Modified, Noindex, Canonical, Author, Mount, SubPath};
use Klxm\Routes\TableSource;

#[AsRoutesSource('news', label: 'News')]
#[FromTable('rex_news', page: 12, language: 'clang_id', param: 'news_id')]
#[Where('status', 1)]
#[Where('category_id', 'NOT IN', [7, 8])]
#[Published(from: 'publish_date', until: 'publish_until')]
#[Join('category', table: 'rex_news_category', on: 'category_id')]
#[Slug(pattern: '{category.name}/{title}')]
#[Title('seo_title_{lang}')]
#[Description('teaser')]
#[Image('image')]
#[Modified('updatedate')]
#[Noindex('noindex')]
#[Author('author')]
#[Mount(40, segment: 'news')]
#[SubPath('ical', ['format' => 'ics'])]
final class NewsRoutes extends TableSource {}
```

| Attribut | Wirkung |
|---|---|
| `FromTable` | Tabelle, Seite (`page`) oder Spalte mit der Seite (`pageColumn`), Sprachspalte (ID oder Code), Parameter, ID-Spalte, `sitemap` |
| `Where` | Bedingung, wiederholbar. Operatoren `= != < <= > >= IN, NOT IN, LIKE, NOT LIKE, NULL, NOT NULL`. Platzhalter `{now} {today} {lang} {lang_code}`. Gilt beim Aufbau der Adressen. |
| `Published` | Veröffentlichungsdatum bzw. -zeitraum, wird bei jeder Anfrage geprüft. Vorher und nachher gibt es 404, der Eintrag fehlt in Sitemap und llms.txt. |
| `Join` | verbundene Tabelle für das Muster der Adresse und für Bedingungen (`alias.spalte`) |
| `Slug` | Spalte oder Muster `{spalte}`, `{alias.spalte}`, `{id}`; `withId` hängt die ID an |
| `Title`, `Description`, `Image`, `Modified`, `Noindex`, `Canonical`, `Author` | Spalten für Seitenkopf und schema.org. Mit `{lang}` je Sprache; JSON-Felder je Sprache (yform_lang_fields) werden erkannt. |
| `Mount` | weitere Seite für dieselben Datensätze, wiederholbar. Kanonisch bleibt der erste Einhängepunkt. |
| `SubPath` | Zusatzadresse unter jedem Eintrag |

Dasselbe gibt es ohne Code als Profil: `ProfileSource::store('news', 'News', [...])` mit den Schlüsseln aus
`TableConfig::fromArray()`. Eine Klasse mit derselben Kennung geht vor.

Bedingungen mit `{today}` brauchen einen täglichen Neuaufbau: `bin/console routes:rebuild` (als Cronjob).
Veröffentlichungsdaten über `#[Published]` brauchen ihn nicht.

Eigene Quellen ohne Tabelle schreiben `RouteSource::entries()` selbst. Nach Änderungen rufen sie
`Routes::rebuildSource('key')`, `Routes::put($entry)` oder `Routes::remove('key', $id)` auf.

## Weiterleitungen im Code

```php
use Klxm\Routes\Attribute\AsRoutesRedirects;
use Klxm\Routes\RedirectDefinition;

#[AsRoutesRedirects('relaunch-2026')]
final class Relaunch extends RedirectDefinition
{
    public function rules(): iterable
    {
        yield ['source' => '/alt/kontakt.html', 'target' => 'redaxo://12'];
        yield ['source' => '/blog/*', 'target' => '/aktuelles/*', 'code' => 308];
        yield ['source' => '/aktion', 'code' => 410];
        yield ['source' => '/katalog', 'target' => 'media://katalog-2026.pdf', 'site' => 'shop'];
    }
}
```

Aus PHP heraus gibt es außerdem `Redirects::save()`, `Redirects::explain($adresse, $site)` (welche Regel greift),
`Redirects::export()` und `Redirects::import($csv)`.

## Link-Schemata

```php
use Klxm\Routes\Attribute\AsRoutesLinkScheme;
use Klxm\Routes\LinkScheme;

#[AsRoutesLinkScheme('produkt', 'Produkt')]
final class ProductLinks extends LinkScheme
{
    public function url(string $value, int $languageId): ?string
    {
        return Shop::productUrl((int) $value, $languageId);   // null = gibt es nicht
    }
}
```

Eingebaut sind `redaxo://ID[@sprache][#anker]`, `route://quelle/ID[@sprache]` und `media://datei`. Die Schemata
gelten in Weiterleitungen, im Canonical-Feld, bei Seiten als Weiterleitung und in `LinkSchemes::url()`.

## Eigene Adressen und Endpunkte

```php
use Klxm\Routes\Attribute\AsRoutesEndpoint;

final class Feeds
{
    #[AsRoutesEndpoint('/feed.xml')]
    public static function feed(): void
    {
        Router::respond(Feed::xml(Router::site()), 'application/rss+xml; charset=utf-8');
    }
}

Router::resolver(static fn (string $path, int $lang, array $query, Site $site): ?RouteMatch => …);
```

## Seitenkopf

```php
<title><?= escape(Head::title()) ?></title>
<?= Head::render() ?>
```

`Head::override(['title' => …, 'description' => …, 'image' => …, 'canonical' => …])` überschreibt Werte aus einem
Block heraus. Eigene Knoten für schema.org kommen über `PageMeta::$jsonLd` im Extension Point `PageMetaResolved` dazu.
Den ganzen Graph ersetzt der Extension Point `StructuredGraph`, die Organisation der Extension Point `Organization`.

## SEO-Einstellungen der Seiten

```php
use Klxm\Routes\Pages;
use Klxm\Routes\PageSettings;

$s = Pages::get($id, $lang);
Pages::save($id, $lang, PageSettings::fromArray([...$s->toArray(), 'description' => '…', 'type' => 'ContactPage']));
```

## Hinweise und Prüfung

`Advice::page($article)` liefert Wertung und Hinweise einer Seite, `Advice::site($site, $lang)` die Seiten mit offenen
Punkten. Das ist für eigene Oberflächen gedacht, die Texte sind auf Redakteure zugeschnitten. `Check::run()` und
`bin/console routes:check` liefern die technische Prüfung für Admins.

## Eine Anmeldung für alle Domains

`Sso::domains()` liefert die Domains mit Anmeldestatus, Adresse von Website und Backend sowie eine Adresse zum
Wechseln. `Sso::switchUrl($host, $path)` meldet auf einer anderen Domain an und öffnet dort die Seite. Mehr steht
in [Konzept](konzept.md).

## Extension Points

| Klasse | Wann |
|---|---|
| `RoutesRebuilt` | Adressen neu berechnet |
| `ArticleMeta` | Daten des Seitenkopfs einer Seite, bevor Quellen und Blöcke sie ergänzen |
| `PageMetaResolved` | fertige Daten des Seitenkopfs |
| `StructuredGraph`, `Organization` | schema.org |
| `SitemapEntries` | Einträge der Sitemap einer Website auf einer Domain |
| `RobotsTxt` | Regeln und fertiger Text der robots.txt |
| `LlmsTxt` | Abschnitte der llms.txt |
| `RedirectMatched` | Ziel einer Weiterleitung, bevor sie greift |
| `NotFound` | Seite für 404/410 |
| `PageAddressChanged`, `UrlFormatChanged` | Adresse einer Seite bzw. Endung geändert |
| `ShortlinkPath`, `ShortlinkAdded`, `ShortlinkDeleted` | Kurzlinks |

## Konsole

| Befehl | Zweck |
|---|---|
| `routes:rebuild` | Adressen von Seiten und Quellen neu berechnen |
| `routes:check` | Prüfung, Exit-Code 1 bei Fehlern |
| `cronjob:run routes_indexnow` | IndexNow melden (läuft sonst alle 10 Minuten als Cronjob des Cores) |
