<?php

use Klxm\Routes\RoutesAddon;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Markdown\Markdown;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

$addon = RoutesAddon::instance();
$files = ['README.de.md' => I18n::msg('routes_docs_overview'), 'docs/entwickler.md' => I18n::msg('routes_docs_developer'), 'docs/konzept.md' => I18n::msg('routes_docs_concept')];
if (!str_starts_with(I18n::getLocale(), 'de')) {
    $files = ['README.md' => I18n::msg('routes_docs_overview')] + array_slice($files, 1, null, true);
}
$file = Request::get('file', 'string', (string) array_key_first($files));
$file = isset($files[$file]) ? $file : (string) array_key_first($files);
$nav = '';
foreach ($files as $f => $label) {
    $nav .= '<a class="rex-button" data-size="sm"' . ($f === $file ? ' data-variant="primary"' : '') . ' href="' . Url::currentBackendPage(['file' => $f]) . '">' . $label . '</a> ';
}
$md = is_file($addon->getPath($file)) ? (string) file_get_contents($addon->getPath($file)) : '';
echo new Section(title: $files[$file], options: Html::raw($nav), body: Html::raw('<div class="rex-docs-content">' . str_replace('<table>', '<table class="rex-table">', Markdown::factory()->parse($md)) . '</div>'))->render();
