<?php

use Klxm\Routes\Check;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

use function Redaxo\Core\View\escape;

$rows = Check::run();
$labels = ['error' => I18n::msg('routes_level_error'), 'warn' => I18n::msg('routes_level_warn'), 'info' => I18n::msg('routes_level_info')];
$counts = array_count_values(array_column($rows, 'level'));
$body = '<p>' . I18n::rawMsg('routes_check_summary', $counts['error'] ?? 0, $counts['warn'] ?? 0, $counts['info'] ?? 0) . '</p>';
if ([] === $rows) {
    $body .= '<p>' . I18n::msg('routes_check_none') . '</p>';
} else {
    $body .= '<table class="rex-table"><thead><tr><th>' . I18n::msg('routes_level') . '</th><th>' . I18n::msg('routes_area') . '</th><th>' . I18n::msg('routes_finding') . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $body .= '<tr><td><span class="rex-badge" data-variant="' . ('error' === $r['level'] ? 'danger' : ('warn' === $r['level'] ? 'warning' : 'info')) . '">' . $labels[$r['level']] . '</span></td>'
            . '<td>' . escape($r['area']) . '</td><td>' . escape($r['text']) . ('' !== $r['url'] ? '<br><a href="' . escape($r['url']) . '" target="_blank" rel="noopener"><small>' . escape($r['url']) . '</small></a>' : '') . '</td></tr>';
    }
    $body .= '</tbody></table>';
}
echo new Section(title: I18n::rawMsg('routes_check'), body: Html::raw($body))->render();
