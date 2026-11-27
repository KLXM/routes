<?php

use Klxm\Routes\Check;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

use function Redaxo\Core\View\escape;

$rows = Check::run();
$labels = ['error' => 'Fehler', 'warn' => 'Warnung', 'info' => 'Hinweis'];
$counts = array_count_values(array_column($rows, 'level'));
$body = '<p>' . ($counts['error'] ?? 0) . ' Fehler, ' . ($counts['warn'] ?? 0) . ' Warnungen, ' . ($counts['info'] ?? 0) . ' Hinweise. '
    . 'Dieselbe Prüfung auf der Konsole: <code>bin/console routes:check</code>. Hinweise für Redakteure je Seite stehen in der Seitenleiste des Artikels („SEO &amp; KI“).</p>';
if ([] === $rows) {
    $body .= '<p>Keine Auffälligkeiten.</p>';
} else {
    $body .= '<table class="rex-table"><thead><tr><th>Stufe</th><th>Bereich</th><th>Befund</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $body .= '<tr><td><span class="rex-badge" data-variant="' . ('error' === $r['level'] ? 'danger' : ('warn' === $r['level'] ? 'warning' : 'info')) . '">' . $labels[$r['level']] . '</span></td>'
            . '<td>' . escape($r['area']) . '</td><td>' . escape($r['text']) . ('' !== $r['url'] ? '<br><a href="' . escape($r['url']) . '" target="_blank" rel="noopener"><small>' . escape($r['url']) . '</small></a>' : '') . '</td></tr>';
    }
    $body .= '</tbody></table>';
}
echo new Section(title: I18n::msg('routes_check'), body: Html::raw($body))->render();
