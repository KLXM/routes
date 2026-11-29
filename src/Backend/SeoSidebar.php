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
use Redaxo\Core\Form\FieldRow;
use Redaxo\Core\Form\Widget\CheckboxInput;
use Redaxo\Core\Form\Widget\Input;
use Redaxo\Core\Form\Widget\MediaInput;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Form\Widget\Textarea;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Badge;
use Redaxo\Core\View\Component\BadgeVariant;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\HtmlAttributes;
use Redaxo\Core\View\Renderable;

use function count;
use function Redaxo\Core\View\escape;

/**
 * Sidebar of a page in the backend: score and hints for search engines and AI (Advice), SEO settings and address –
 * the same as fluid offers on the website. Compact: score and summary on top, hints and fields in collapsible groups
 * (open when they hold a value), link fields with the linkmap, the image with the media pool.
 *
 * @internal
 */
final class SeoSidebar
{
    private const string CSRF = 'routes_seo';
    private const string FORM = 'routes-seo-form';
    private const array IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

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
        $open = array_values(array_filter($advice['hints'], static fn (array $h): bool => 'ok' !== $h['level']));
        $todos = count(array_filter($open, static fn (array $h): bool => 'todo' === $h['level']));

        // head: score as badge and a short summary
        $score = $advice['score'];
        $variant = $score >= 85 ? BadgeVariant::Success : ($score >= 65 ? BadgeVariant::Warning : BadgeVariant::Danger);
        $summary = [] === $open ? I18n::msg('routes_advice_none') : I18n::msg('routes_seo_summary', $todos, count($open) - $todos);
        $body = '<p>' . new Badge(I18n::msg('routes_score', (string) $score), $variant)->render() . ' ' . escape($summary) . '</p>'
            . ('' !== $msg ? '<p class="rex-field-note">' . escape($msg) . '</p>' : '');

        // hints: collapsed, the number in the title
        $content = '';
        if ([] !== $open) {
            $list = '';
            foreach ($open as $h) {
                $list .= '<li><b>' . escape($h['topic']) . ':</b> ' . escape($h['text']) . '</li>';
            }
            $content .= self::group(I18n::rawMsg('routes_seo_hints', count($open)), '<ul class="rex-docs-content">' . $list . '</ul>', false);
        }
        $footer = '';
        if (Perm::has($user, Perm::SEO)) {
            $content .= self::form($article, $todos > 0);
            $footer = '<button class="rex-button" data-variant="primary" type="submit" form="' . self::FORM . '">' . I18n::msg('routes_save') . '</button>';
        }

        return $ep->subject . new Section(title: I18n::rawMsg('routes_seo'), body: Html::raw($body), content: Html::raw($content), footer: Html::raw($footer),
            collapsible: true, collapsed: $score >= 85 && '' === $msg)->render();
    }

    /** Accordion inside the sidebar: a collapsible section of the core */
    private static function group(string $title, string $body, bool $open): string
    {
        return new Section(title: $title, body: Html::raw($body), collapsible: true, collapsed: !$open, headingLevel: 3)->render();
    }

    private static function form(Article $article, bool $todos): string
    {
        $s = Pages::get($article->id, $article->languageId);
        $id = static fn (string $name): string => 'routes-seo-' . $name;
        $row = static fn (Renderable $widget, string $label, ?string $labelFor = null, ?string $note = null): string => new FieldRow($widget, $label, labelFor: $labelFor, note: $note, vertical: true)->render();
        $check = static fn (string $name, bool $on, string $label): string => new CheckboxInput('routes_seo[' . $name . ']', $label, $on)->render();
        $codes = [];
        foreach (PageSettings::REDIRECT_CODES as $c) {
            $codes[$c] = I18n::msg('routes_code_' . $c);
        }
        $home = Article::getSiteStartArticleId() === $article->id;

        $search = ($home ? '' : $row(new Input('routes_seo[slug]', (string) Routes::slug($article->id, $article->languageId), $id('slug'), attributes: new HtmlAttributes(['spellcheck' => 'false'])), I18n::msg('routes_slug')))
            . $row(new Input('routes_seo[title]', $s->title, $id('title'), attributes: new HtmlAttributes(['maxlength' => 191])), I18n::msg('routes_seo_title'))
            . $row(new Textarea('routes_seo[description]', $s->description, $id('description'), rows: 3, attributes: new HtmlAttributes(['maxlength' => 400])), I18n::msg('routes_seo_description'))
            . $row(new SelectInput('routes_seo[type]', array_combine(PageSettings::TYPES, PageSettings::TYPES), $s->type, $id('type')), I18n::msg('routes_page_type'));
        $social = $row(new MediaInput('routes_seo[image]', $id('image'), '' !== $s->image ? $s->image : null, types: self::IMAGE_TYPES, preview: true), I18n::msg('routes_seo_image'));
        $visibility = $check('noindex', $s->noindex, I18n::msg('routes_noindex')) . $check('nofollow', $s->nofollow, I18n::msg('routes_nofollow'))
            . $check('no_sitemap', !$s->sitemap, I18n::msg('routes_no_sitemap'));
        $links = $row(LinkInput::render('routes_seo[canonical]', $id('canonical'), $s->canonical, $article->languageId, I18n::msg('routes_link_placeholder')), I18n::msg('routes_canonical'), $id('canonical'))
            . $row(LinkInput::render('routes_seo[redirect]', $id('redirect'), $s->redirect, $article->languageId, I18n::msg('routes_link_placeholder')), I18n::msg('routes_page_redirect'), $id('redirect'))
            . $row(new SelectInput('routes_seo[redirectCode]', $codes, (string) $s->redirectCode, $id('code')), I18n::msg('routes_redirect_code'));

        return '<form id="' . self::FORM . '" method="post" action="' . escape(Request::server('REQUEST_URI', 'string', '')) . '">' . CsrfToken::factory(self::CSRF)->getHiddenField()
            . '<input type="hidden" name="routes_seo[save]" value="1">'
            . self::group(I18n::rawMsg('routes_seo_group_search'), $search, $todos || '' !== $s->title || '' !== $s->description)
            . self::group(I18n::rawMsg('routes_seo_group_social'), $social, '' !== $s->image)
            . self::group(I18n::rawMsg('routes_seo_group_visibility'), $visibility, $s->noindex || $s->nofollow || !$s->sitemap)
            . self::group(I18n::rawMsg('routes_seo_group_links'), $links, '' !== $s->canonical || '' !== $s->redirect)
            . '</form>';
    }

    private static function save(Article $article): string
    {
        $v = (array) Request::post('routes_seo', 'array', []);
        if (empty($v['save']) || !Perm::has(Core::getUser(), Perm::SEO)) {
            return '';
        }
        if (!CsrfToken::factory(self::CSRF)->isValid()) {
            return I18n::msg('csrf_token_invalid');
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

        return I18n::msg('routes_seo_saved');
    }
}
