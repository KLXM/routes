<?php

use Klxm\Routes\AppIcons;
use Klxm\Routes\Backend\DomainNav;
use Klxm\Routes\Settings;
use Klxm\Routes\WebApp;
use Redaxo\Core\Form\Form;
use Redaxo\Core\Form\SubmitButton;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Translation\Translatable;
use Redaxo\Core\View\Component\Badge;
use Redaxo\Core\View\Component\BadgeVariant;
use Redaxo\Core\View\Component\Breakpoint;
use Redaxo\Core\View\Component\ButtonVariant;
use Redaxo\Core\View\Component\Grid;
use Redaxo\Core\View\Component\GridColumn;
use Redaxo\Core\View\Component\GridColumnRule;
use Redaxo\Core\View\Component\GridGap;
use Redaxo\Core\View\Component\GridLayoutSplit;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

[$name, $domain] = DomainNav::current();
echo DomainNav::render($name);
$fixed = Settings::fixed($name, 'app');
if ($fixed) {
    echo Message::info(I18n::msg('routes_domain_fixed'));
}

// ---------------------------------------------------------------- handle the forms
$settings = clone Settings::app($name);
$form = new Form($settings, name: 'routes_app', disabled: $fixed ? array_keys(get_object_vars($settings)) : [], buttons: [
    new SubmitButton('preview', new Translatable('routes_app_preview_button'), ButtonVariant::Secondary),
    SubmitButton::save(),
]);
if (!$fixed && $form->handleRequest() && !$form->isSubmittedBy('preview')) {
    Settings::saveApp($name, $settings);
    echo Message::success(I18n::msg('routes_saved'));
}

$languageForms = [];
foreach ($domain->getClangs() as $languageId) {
    $language = Language::get($languageId);
    if (null === $language) {
        continue;
    }
    $values = clone Settings::appLanguage($name, $languageId);
    $languageForm = new Form($values, name: 'routes_app_lang_' . $languageId, disabled: $fixed ? array_keys(get_object_vars($values)) : []);
    if (!$fixed && $languageForm->handleRequest()) {
        Settings::saveAppLanguage($name, $languageId, $values);
        echo Message::success(I18n::msg('routes_saved'));
    }
    $languageForms[$languageId] = [$language, $languageForm];
}

// ---------------------------------------------------------------- preview and files
$title = WebApp::name($domain, $domain->getStartClang());
$problem = AppIcons::problem($settings);
$pictures = AppIcons::preview($settings, $title);
$tiles = [];
foreach ([
    ['favicon', 32, 'routes_app_preview_favicon'], ['svg', 32, 'routes_app_preview_svg'], ['any', 96, 'routes_app_preview_any'],
    ['apple', 90, 'routes_app_preview_apple'], ['maskable', 96, 'routes_app_preview_maskable'],
] as [$key, $size, $label]) {
    if (isset($pictures[$key])) {
        $tiles[] = Html::raw('<figure><img src="' . escape($pictures[$key]) . '" width="' . $size . '" height="' . $size . '" alt=""><figcaption><small>' . I18n::msg($label) . '</small></figcaption></figure>');
    }
}
$preview = (null !== $problem ? Message::warning(I18n::msg($problem)) : '')
    . (!$settings->active ? Message::info(I18n::msg('routes_app_inactive')) : '')
    . ([] !== $tiles ? new Grid($tiles, layout: new GridLayoutSplit(Breakpoint::Sm))->render() : '')
    . '<p><strong>' . escape(WebApp::shortName($domain, $domain->getStartClang())) . '</strong> · ' . escape($title) . '</p>';

$base = rtrim($domain->getUrl(), '/');
$files = '';
foreach (['/favicon.ico', '/favicon.svg', '/apple-touch-icon.png', '/icon-512.png', '/icon-maskable-512.png', '/manifest.webmanifest', '/sw.js'] as $path) {
    $on = $settings->active && match ($path) {
        '/favicon.svg' => AppIcons::hasSvg($settings),
        '/manifest.webmanifest' => $settings->manifest,
        '/sw.js' => $settings->manifest && $settings->offline,
        default => null === $problem,
    };
    $files .= '<tr><td>' . new Badge($on ? I18n::msg('routes_app_file_on') : I18n::msg('routes_app_file_off'), $on ? BadgeVariant::Success : BadgeVariant::Neutral)->render()
        . '</td><td><a href="' . escape($base . $path) . '" target="_blank" rel="noopener"><code>' . escape($path) . '</code></a></td></tr>';
}

// ---------------------------------------------------------------- layout: settings left (sections with pairs of fields), preview right
$rows = static fn (Form $f, array $names): string => implode('', array_map(static fn (string $n): string => (string) $f->row($n), $names));
$pair = static fn (Form $f, array ...$columns): string => new Grid(array_map(static fn (array $names): Html => Html::raw($rows($f, $names)), $columns),
    layout: new GridLayoutSplit(Breakpoint::Sm), gap: GridGap::Large)->render()->__toString();
$section = static fn (string $title, string $body): string => new Section(title: $title, body: Html::raw($body))->render()->__toString();

$settingsHtml = $form->capture(static function (Form $f) use ($rows, $pair, $section): void {
    echo $section(I18n::msg('routes_app_icon'), $rows($f, ['active'])
        . $pair($f, ['mode', 'text', 'image', 'svg'], ['shape', 'dot', 'dotColor']));
    echo $section(I18n::msg('routes_app_colors'), $pair($f, ['bg', 'theme'], ['fg', 'background'])
        . $rows($f, ['dark'])
        . $pair($f, ['darkBg', 'themeDark'], ['darkFg']));
    echo new Section(title: I18n::msg('routes_app_pwa'), body: Html::raw($pair($f, ['manifest', 'display'], ['offline', 'shortcuts']) . $f->rest()), footer: $f->buttons())->render();
}, ['data-routes-app' => '']);

$names = [];
foreach ($languageForms as [$language, $languageForm]) {
    $names[] = Html::raw((string) $languageForm->capture(static function (Form $f) use ($rows, $language): void {
        echo new Section(title: I18n::msg('routes_app_language', escape($language->name)), body: Html::raw($rows($f, ['name', 'shortName', 'description'])), footer: $f->buttons())->render();
    }));
}

echo new Grid([
    new GridColumn(new Section(title: I18n::msg('routes_app_preview'), body: Html::raw($preview)), [new GridColumnRule(Breakpoint::Lg, width: 8)]),
    new GridColumn(new Section(title: I18n::msg('routes_app_files'), content: Html::raw('<table class="rex-table"><tbody>' . $files . '</tbody></table>')), [new GridColumnRule(Breakpoint::Lg, width: 4)]),
], gap: GridGap::Large)->render();
echo $settingsHtml;
if ([] !== $names) {
    echo new Grid($names, layout: new GridLayoutSplit(Breakpoint::Md), gap: GridGap::Large)->render();
}
