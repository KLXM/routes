<?php

use Klxm\Routes\Backend\DomainNav;
use Klxm\Routes\SchemeChange;
use Klxm\Routes\Settings;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Form\Form;
use Redaxo\Core\Form\SubmitButton;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Translation\Translatable;
use Redaxo\Core\View\Component\ButtonVariant;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

[$name] = DomainNav::current();
echo DomainNav::render($name);
$settings = clone Settings::scheme($name);
$fixed = Settings::fixed($name, 'scheme');
$form = new Form($settings, name: 'routes_scheme', title: escape($name), disabled: $fixed ? array_keys(get_object_vars($settings)) : [], buttons: [
    new SubmitButton('preview', new Translatable('routes_scheme_preview'), ButtonVariant::Secondary),
    SubmitButton::save(),
]);
$preview = null;
if ($fixed) {
    echo Message::info(I18n::msg('routes_domain_fixed'));
} elseif ($form->handleRequest()) {
    if ($form->isSubmittedBy('preview')) {
        $preview = SchemeChange::preview($name, $settings);
    } else {
        $added = SchemeChange::apply($name, $settings);
        echo Message::success(I18n::msg('routes_saved') . ($added > 0 ? ' ' . I18n::msg('routes_scheme_redirects_added', $added) : ''));
    }
}
echo Message::info(I18n::msg('routes_scheme_intro'));
echo $form->render();

$preview ??= SchemeChange::preview($name, $settings);
$changed = array_filter($preview, static fn (array $r): bool => $r['old'] !== $r['new']);
$collisions = count(array_filter($preview, static fn (array $r): bool => $r['collision']));
$rows = '';
$multi = Language::count() > 1;
foreach (array_slice([...array_filter($preview, static fn (array $r): bool => $r['collision']), ...array_filter($changed, static fn (array $r): bool => !$r['collision']), ...array_filter($preview, static fn (array $r): bool => $r['old'] === $r['new'] && !$r['collision'])], 0, 80) as $r) {
    $article = Article::get($r['id'], $r['language']);
    $rows .= '<tr><td>' . escape($article->name ?? (string) $r['id']) . ($multi ? ' <small>' . escape(Language::get($r['language'])->code ?? '') . '</small>' : '') . '</td>'
        . '<td><code>' . escape($r['old']) . '</code></td><td>' . ($r['old'] === $r['new'] ? '=' : '<code>' . escape($r['new']) . '</code>') . ($r['collision'] ? ' <strong>' . I18n::msg('routes_scheme_collision') . '</strong>' : '') . '</td></tr>';
}
$summary = I18n::msg('routes_scheme_summary', count($changed), count($preview)) . ($collisions > 0 ? ' ' . I18n::msg('routes_scheme_collisions', $collisions) : '');
echo new Section(title: I18n::msg('routes_scheme_preview'), body: Html::raw(
    ($collisions > 0 ? Message::warning($summary) : '<p>' . $summary . '</p>')
    . '<table class="rex-table"><thead><tr><th>' . I18n::msg('routes_advice_page') . '</th><th>' . I18n::msg('routes_scheme_now') . '</th><th>' . I18n::msg('routes_scheme_then') . '</th></tr></thead><tbody>' . $rows . '</tbody></table>',
))->render();
