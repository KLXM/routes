<?php

use Klxm\Routes\Advice;
use Klxm\Routes\Website;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

use function Redaxo\Core\View\escape;

foreach (Website::domains() as $name => $domain) {
    $rows = '';
    foreach (Advice::site($domain) as $r) {
        $rows .= '<tr><td>' . $r['score'] . '</td><td><a href="' . escape($r['url']) . '" target="_blank" rel="noopener">' . escape($r['name']) . '</a></td><td>' . escape($r['first']) . '</td></tr>';
    }
    $body = '' === $rows ? '<p>' . I18n::msg('routes_advice_none') . '</p>'
        : '<table class="rex-table"><thead><tr><th>' . I18n::msg('routes_advice_score') . '</th><th>' . I18n::msg('routes_advice_page') . '</th><th>' . I18n::msg('routes_advice_first') . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    echo new Section(title: (string) $name, body: Html::raw($body))->render();
}
