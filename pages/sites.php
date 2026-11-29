<?php

use Klxm\Routes\AiCrawlers;
use Klxm\Routes\Domain;
use Klxm\Routes\DomainRole;
use Klxm\Routes\IndexNow;
use Klxm\Routes\Site;
use Klxm\Routes\Sites;
use Klxm\Routes\SiteSettings;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Widget\ArticleInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('routes_sites');
$func = Request::post('func', 'string', '');
if ('' !== $func) {
    if (!$csrf->isValid()) {
        echo Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        try {
            switch ($func) {
                case 'site_save':
                    $key = Request::post('key', 'string', '') ?: trim(Request::post('new_key', 'string', ''));
                    $old = Sites::get($key);
                    $raw = (array) Request::post('s', 'array', []);
                    $settings = SiteSettings::fromArray([...($old?->settings ?? new SiteSettings())->toArray(), ...$raw,
                        ...array_fill_keys(array_diff(['llms', 'llmsFull', 'markdown', 'locked', 'previews', 'flat', 'indexNow'], array_keys($raw)), false)]);
                    if ($settings->indexNow && '' === $settings->indexNowKey) {
                        $settings = SiteSettings::fromArray([...$settings->toArray(), 'indexNowKey' => IndexNow::newKey()]);
                    }
                    $languages = array_values(array_filter(array_map('intval', (array) Request::post('languages', 'array', [])), Language::exists(...)));
                    $notFound = Request::post('notfound', 'int', 0);
                    if (Site::MAIN !== $key && !(Sites::get($key)?->isMain() ?? false) && !Article::get(Request::post('root', 'int', 0))) {
                        throw new InvalidArgumentException(I18n::msg('routes_error_root'));   // the article picker has no „required“
                    }
                    Sites::save(new Site($key, trim(Request::post('name', 'string', '')), Request::post('root', 'int', 0), Request::post('single', 'bool', false),
                        Request::post('mirror', 'bool', false), $notFound > 0 && Article::get($notFound) ? $notFound : null,
                        count($languages) === Language::count() ? [] : $languages, $settings));
                    echo Message::success(I18n::msg('routes_saved'));
                    break;
                case 'site_delete':
                    Sites::delete(Request::post('key', 'string', ''));
                    echo Message::success(I18n::msg('routes_deleted'));
                    break;
                case 'domain_save':
                    $langs = array_values(array_filter(array_map('intval', (array) Request::post('languages', 'array', [])), Language::exists(...)));
                    $default = Request::post('default_language', 'int', 0);
                    if ($default > 0) {
                        $langs = array_values(array_unique([$default, ...$langs]));   // the language without prefix comes first
                    }
                    Sites::saveDomain(new Domain(Request::post('host', 'string', ''), Request::post('site', 'string', Site::MAIN),
                        DomainRole::tryFrom(Request::post('role', 'string', '')) ?? DomainRole::Primary, $langs,
                        Request::post('https', 'bool', false), Request::post('id', 'int', 0)));
                    echo Message::success(I18n::msg('routes_saved'));
                    break;
                case 'domain_delete':
                    Sites::deleteDomain(Request::post('id', 'int', 0));
                    echo Message::success(I18n::msg('routes_deleted'));
                    break;
            }
        } catch (Throwable $e) {
            echo Message::error($e->getMessage());
        }
    }
}

$form = static fn (string $func, string $inner, string $extra = ''): string => '<form method="post" action="' . Url::currentBackendPage() . '">' . $csrf->getHiddenField()
    . '<input type="hidden" name="func" value="' . $func . '">' . $inner . $extra . '</form>';
$check = static fn (string $name, bool $on, string $label, bool $dis = false): string => '<label class="rex-form-check"><input type="checkbox" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . ($dis ? ' disabled' : '') . '> ' . $label . '</label><br>';

$siteForm = static function (?Site $site) use ($form, $check): string {
    $s = $site->settings ?? new SiteSettings();
    $dis = (bool) $site?->isCode();
    $d = $dis ? ' disabled' : '';
    $langs = '';
    foreach (Language::getAll() as $l) {
        $langs .= '<label class="rex-form-check"><input type="checkbox" name="languages[]" value="' . $l->id . '"' . (null === $site || $site->hasLanguage($l->id) ? ' checked' : '') . $d . '> ' . escape($l->name) . '</label><br>';
    }
    $ai = '';
    foreach (AiCrawlers::cases() as $c) {
        $ai .= '<option value="' . $c->value . '"' . ($s->ai === $c ? ' selected' : '') . '>' . I18n::msg('routes_ai_' . $c->value) . '</option>';
    }
    $main = null !== $site && $site->isMain();
    $id = static fn (string $field): string => 'routes-site-' . ($site->key ?? 'new') . '-' . $field;
    $inner = '<input type="hidden" name="key" value="' . escape($site->key ?? '') . '"><table class="rex-table"><tbody>'
        . (null === $site ? '<tr><th>' . I18n::msg('routes_key') . '</th><td><input class="rex-input" name="new_key" required pattern="[a-z0-9][a-z0-9_-]{0,63}" placeholder="shop"></td></tr>' : '')
        . '<tr><th>' . I18n::msg('routes_name') . '</th><td><input class="rex-input" name="name" value="' . escape($site->name ?? '') . '"' . $d . '></td></tr>'
        . ($main ? '' : '<tr><th><label for="' . $id('root') . '">' . I18n::msg('routes_root') . '</label></th><td>' . new ArticleInput('root', $id('root'), $site?->root ?: null, disabled: $dis)->render()
            . $check('single', $site->single ?? false, I18n::msg('routes_single'), $dis) . $check('mirror', $site->mirror ?? false, I18n::msg('routes_mirror'), $dis) . '</td></tr>')
        . '<tr><th><label for="' . $id('notfound') . '">' . I18n::msg('routes_notfound') . '</label></th><td>' . new ArticleInput('notfound', $id('notfound'), $site?->notFound, disabled: $dis)->render() . '</td></tr>'
        . '<tr><th>' . I18n::msg('routes_languages') . '</th><td>' . $langs . '</td></tr>'
        . '<tr><th>' . I18n::msg('routes_title_template') . '</th><td><input class="rex-input" name="s[title]" value="' . escape($s->title) . '"' . $d . '><p class="rex-field-note">{title} {sep} {site} {parent} {lang} {domain}</p></td></tr>'
        . '<tr><th>' . I18n::msg('routes_site_description') . '</th><td><textarea class="rex-input" name="s[description]" rows="2"' . $d . '>' . escape($s->description) . '</textarea></td></tr>'
        . '<tr><th>' . I18n::msg('routes_ai_crawlers') . '</th><td><select class="rex-input" name="s[ai]"' . $d . '>' . $ai . '</select></td></tr>'
        . '<tr><th>GEO &amp; SEO</th><td>' . $check('s[llms]', $s->llms, '/llms.txt', $dis) . $check('s[llmsFull]', $s->llmsFull, '/llms-full.txt', $dis) . $check('s[markdown]', $s->markdown, I18n::msg('routes_markdown'), $dis)
            . $check('s[locked]', $s->locked, I18n::msg('routes_locked'), $dis) . $check('s[previews]', $s->previews, I18n::msg('routes_previews'), $dis)
            . $check('s[flat]', $s->flat, I18n::msg('routes_flat'), $dis) . $check('s[indexNow]', $s->indexNow, 'IndexNow', $dis) . '</td></tr>'
        . '<tr><th>' . I18n::msg('routes_skip_categories') . '</th><td><select class="rex-input" name="s[skipCategories]"' . $d . '><option value="0">' . I18n::msg('routes_skip_never') . '</option><option value="1"' . (1 === $s->skipCategories ? ' selected' : '') . '>' . I18n::msg('routes_skip_empty') . '</option><option value="2"' . (2 === $s->skipCategories ? ' selected' : '') . '>' . I18n::msg('routes_skip_always') . '</option></select></td></tr>'
        . '<tr><th>robots.txt</th><td><textarea class="rex-input" name="s[robots]" rows="3"' . $d . '>' . escape($s->robots) . '</textarea></td></tr>'
        . '</tbody></table>';

    return $dis ? $inner . '<p class="rex-field-note">' . I18n::msg('routes_from_code', (string) $site->class) . '</p>'
        : $form('site_save', $inner, '<p><button class="rex-button" data-variant="primary" type="submit">' . I18n::msg('routes_save') . '</button></p>');
};

foreach (Sites::all() as $site) {
    $domains = '<table class="rex-table"><thead><tr><th>' . I18n::msg('routes_domain') . '</th><th>' . I18n::msg('routes_role') . '</th><th>' . I18n::msg('routes_languages') . '</th><th>https</th><th></th></tr></thead><tbody>';
    foreach (Sites::domainsOf($site) as $dm) {
        $domains .= '<tr><td>' . escape($dm->host) . '</td><td>' . $dm->role->value . '</td><td>' . escape([] !== $dm->languages ? implode(', ', array_map(static fn (int $id): string => Language::get($id)->name ?? (string) $id, $dm->languages)) : I18n::msg('routes_all')) . '</td><td>' . ($dm->https ? '✓' : '–') . '</td><td>'
            . ($site->isCode() ? '' : $form('domain_delete', '<input type="hidden" name="id" value="' . $dm->id . '"><button class="rex-button" data-size="sm" type="submit">✕</button>')) . '</td></tr>';
    }
    $langs = '';
    $defaults = '<option value="0">' . I18n::msg('routes_site_default_language') . '</option>';
    foreach (Language::getAll() as $l) {
        if ($site->hasLanguage($l->id)) {
            $langs .= '<label><input type="checkbox" name="languages[]" value="' . $l->id . '"> ' . escape($l->name) . '</label> ';
            $defaults .= '<option value="' . $l->id . '">' . escape($l->name) . '</option>';
        }
    }
    $domains .= '</tbody></table>' . ($site->isCode() ? '' : $form('domain_save', '<input type="hidden" name="site" value="' . escape($site->key) . '">'
        . '<input class="rex-input" name="host" placeholder="www.beispiel.de" required> <select class="rex-input" name="role"><option value="primary">' . I18n::msg('routes_role_primary') . '</option><option value="variant">' . I18n::msg('routes_role_variant') . '</option><option value="alias">' . I18n::msg('routes_role_alias') . '</option></select> '
        . '<br>' . I18n::msg('routes_domain_languages') . ' ' . $langs . ' · ' . I18n::msg('routes_no_prefix') . ' <select class="rex-input" name="default_language">' . $defaults . '</select> <label><input type="checkbox" name="https" value="1" checked> https</label> <button class="rex-button" type="submit">' . I18n::msg('routes_domain_add') . '</button>'));
    $options = $site->isMain() || $site->isCode() ? '' : $form('site_delete', '<input type="hidden" name="key" value="' . escape($site->key) . '"><button class="rex-button" data-size="sm" data-variant="danger" type="submit" data-confirm="' . I18n::msg('routes_site_delete_confirm') . '">' . I18n::msg('routes_delete') . '</button>');
    echo new Section(title: ('' !== $site->name ? $site->name : $site->key) . ' (' . $site->key . ')', options: Html::raw($options), body: Html::raw($siteForm($site) . '<h3>' . I18n::msg('routes_domains') . '</h3>' . $domains), collapsible: true, collapsed: !$site->isMain())->render();
}
echo new Section(title: I18n::rawMsg('routes_site_new'), body: Html::raw($siteForm(null)), collapsible: true, collapsed: true)->render();
