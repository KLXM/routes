<?php

use Klxm\Routes\RoutesAddon;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Util\Markdown\Markdown;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

$addon = RoutesAddon::instance();
$files = ['README.de.md' => 'Überblick', 'docs/entwickler.md' => 'Für Entwickler', 'docs/konzept.md' => 'Konzept'];
$file = Request::get('file', 'string', 'README.de.md');
$file = isset($files[$file]) ? $file : 'README.de.md';
$nav = '';
foreach ($files as $f => $label) {
    $nav .= '<a class="rex-button" data-size="sm"' . ($f === $file ? ' data-variant="primary"' : '') . ' href="' . Url::currentBackendPage(['file' => $f]) . '">' . $label . '</a> ';
}
$md = is_file($addon->getPath($file)) ? (string) file_get_contents($addon->getPath($file)) : '';
echo new Section(title: $files[$file], options: Html::raw($nav), body: Html::raw('<div class="rex-docs-content">' . str_replace('<table>', '<table class="rex-table">', Markdown::factory()->parse($md)) . '</div>'))->render();
