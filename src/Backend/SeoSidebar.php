<?php

namespace Klxm\Routes\Backend;

use Klxm\Routes\Advice;
use Klxm\Routes\Pages;
use Klxm\Routes\PageSettings;
use Klxm\Routes\Perm;
use Klxm\Routes\Router;
use Klxm\Routes\Routes;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ExtensionPoint\ContentPageSidebar;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

use function Redaxo\Core\View\escape;

/**
 * Sidebar of a page in the backend: score and hints for search engines and AI (Advice), SEO settings and address –
 * the same as fluid offers on the website.
 *
 * @internal
 */
final class SeoSidebar
{
    private const string CSRF = 'routes_seo';

    #[AsExtension]
    public static function sidebar(ContentPageSidebar $ep): string
    {
        $user = Core::getUser();
        if (null === $user || !Router::config()->enabled) {
            return $ep->subject;
        }
        $article = $ep->article;
        $msg = self::save($article);
        $advice = Advice::page($article);
        $hints = '';
        foreach ($advice['hints'] as $h) {
            if ('ok' !== $h['level']) {
                $hints .= '<li><b>' . escape($h['topic']) . ':</b> ' . escape($h['text']) . '</li>';
            }
        }
        $body = '<p><strong style="font-size:1.6em">' . $advice['score'] . '</strong> von 100</p>'
            . ('' !== $hints ? '<ul class="rex-docs-content">' . $hints . '</ul>' : '<p>Keine offenen Punkte.</p>');
        if (Perm::has($user, Perm::SEO)) {
            $body .= self::form($article);
        }

        return $ep->subject . ('' !== $msg ? '<p class="rex-field-note">' . escape($msg) . '</p>' : '')
            . new Section(title: 'SEO & KI', body: Html::raw($body), collapsible: true, collapsed: $advice['score'] >= 85)->render();
    }

    private static function form(Article $article): string
    {
        $s = Pages::get($article->id, $article->languageId);
        $types = '';
        foreach (PageSettings::TYPES as $t) {
            $types .= '<option' . ($t === $s->type ? ' selected' : '') . '>' . $t . '</option>';
        }
        $codes = '';
        foreach (PageSettings::REDIRECT_CODES as $c) {
            $codes .= '<option' . ($c === $s->redirectCode ? ' selected' : '') . '>' . $c . '</option>';
        }
        $field = static fn (string $label, string $control): string => '<p><label>' . $label . '<br>' . $control . '</label></p>';
        $check = static fn (string $name, bool $on, string $label): string => '<label><input type="checkbox" name="routes_seo[' . $name . ']" value="1"' . ($on ? ' checked' : '') . '> ' . $label . '</label><br>';

        return '<form method="post" action="' . escape(Request::server('REQUEST_URI', 'string', '')) . '">' . CsrfToken::factory(self::CSRF)->getHiddenField()
            . '<input type="hidden" name="routes_seo[save]" value="1">'
            . (Article::getSiteStartArticleId() !== $article->id ? $field('Adresse (Slug)', '<input class="rex-input" name="routes_seo[slug]" value="' . escape((string) Routes::slug($article->id, $article->languageId)) . '">') : '')
            . $field('Titel für Suchmaschinen', '<input class="rex-input" name="routes_seo[title]" maxlength="191" value="' . escape($s->title) . '">')
            . $field('Beschreibung', '<textarea class="rex-input" name="routes_seo[description]" rows="3" maxlength="400">' . escape($s->description) . '</textarea>')
            . $field('Bild (Medienpool-Datei)', '<input class="rex-input" name="routes_seo[image]" value="' . escape($s->image) . '">')
            . $check('noindex', $s->noindex, 'Nicht indexieren') . $check('nofollow', $s->nofollow, 'Links nicht folgen') . $check('no_sitemap', !$s->sitemap, 'Nicht in Sitemap und llms.txt')
            . $field('Kanonische Adresse', '<input class="rex-input" name="routes_seo[canonical]" value="' . escape($s->canonical) . '" placeholder="redaxo://12 oder https://…">')
            . $field('Weiterleitung auf', '<input class="rex-input" name="routes_seo[redirect]" value="' . escape($s->redirect) . '" placeholder="redaxo://12, /pfad, https://…">')
            . $field('Code', '<select class="rex-input" name="routes_seo[redirectCode]">' . $codes . '</select>')
            . $field('Seitentyp (schema.org)', '<select class="rex-input" name="routes_seo[type]">' . $types . '</select>')
            . '<p><button class="rex-button" data-variant="primary" type="submit">Speichern</button></p></form>';
    }

    private static function save(Article $article): string
    {
        $v = (array) Request::post('routes_seo', 'array', []);
        if (empty($v['save']) || !Perm::has(Core::getUser(), Perm::SEO)) {
            return '';
        }
        if (!CsrfToken::factory(self::CSRF)->isValid()) {
            return 'Sicherheits-Token ungültig – bitte erneut speichern.';
        }
        $link = static fn (string $t): string => 1 === preg_match('~^\d+$~', trim($t)) ? 'redaxo://' . trim($t) : trim($t);
        Pages::save($article->id, $article->languageId, PageSettings::fromArray([
            'title' => (string) ($v['title'] ?? ''), 'description' => (string) ($v['description'] ?? ''), 'image' => (string) ($v['image'] ?? ''),
            'noindex' => !empty($v['noindex']), 'nofollow' => !empty($v['nofollow']), 'sitemap' => empty($v['no_sitemap']),
            'canonical' => $link((string) ($v['canonical'] ?? '')), 'redirect' => $link((string) ($v['redirect'] ?? '')),
            'redirectCode' => (int) ($v['redirectCode'] ?? 301), 'type' => (string) ($v['type'] ?? 'WebPage'),
        ]));
        $slug = trim((string) ($v['slug'] ?? ''));
        if ('' !== $slug && $slug !== Routes::slug($article->id, $article->languageId) && Article::getSiteStartArticleId() !== $article->id) {
            Routes::setAddress($article->id, $article->languageId, $slug, Routes::options($article->id, $article->languageId)->ownPath);
        }

        return 'SEO-Einstellungen gespeichert.';
    }
}
