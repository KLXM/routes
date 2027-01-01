<?php

use Klxm\Routes\Backend\LinkInput;
use Klxm\Routes\Redirects;
use Klxm\Routes\Website;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('routes_redirects');
if ('export' === Request::get('func', 'string', '') && $csrf->isValid()) {
    Response::cleanOutputBuffers();
    Response::sendResource(Redirects::export(), 'text/csv; charset=utf-8', null, null, 'attachment', 'weiterleitungen.csv');
    exit;
}
$func = Request::post('func', 'string', '');
$test = '';
if ('' !== $func) {
    if (!$csrf->isValid()) {
        echo Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        try {
            switch ($func) {
                case 'save':
                    Redirects::save(['source' => Request::post('source', 'string', ''), 'target' => preg_replace('~^\s*(\d+)\s*$~', 'redaxo://$1', Request::post('target', 'string', '')), 'code' => Request::post('code', 'int', 301),
                        'site' => Request::post('site', 'string', ''), 'note' => Request::post('note', 'string', ''), 'keep_query' => Request::post('keep_query', 'bool', false) ? 1 : 0,
                        'expires' => Request::post('expires', 'string', '') ?: null]);
                    echo Message::success(I18n::msg('routes_saved'));
                    break;
                case 'delete':
                    Sql::factory()->setQuery('DELETE FROM ' . Redirects::TABLE . ' WHERE id = ?', [Request::post('id', 'int', 0)]);
                    echo Message::success(I18n::msg('routes_deleted'));
                    break;
                case 'import':
                    $file = $_FILES['csv']['tmp_name'] ?? '';
                    $r = is_uploaded_file($file) ? Redirects::import((string) file_get_contents($file)) : ['saved' => 0, 'errors' => [I18n::msg('routes_import_nofile')]];
                    echo Message::info(I18n::msg('routes_import_done', $r['saved']) . ([] !== $r['errors'] ? '<br>' . implode('<br>', array_map('Redaxo\Core\View\escape', $r['errors'])) : ''));
                    break;
                case 'test':
                    $hit = Redirects::explain(Request::post('address', 'string', ''), Request::post('site', 'string', ''));
                    $test = null === $hit ? I18n::msg('routes_test_none') : I18n::msg('routes_test_hit', (string) $hit['rule']['source'], 410 === $hit['code'] ? I18n::msg('routes_gone') : $hit['location'], $hit['code']);
                    echo Message::info(escape($test));
                    break;
            }
        } catch (Throwable $e) {
            echo Message::error(escape($e->getMessage()));
        }
    }
}
echo Message::info(I18n::rawMsg('routes_rules_intro', escape(Url::backendPage('yrewrite/forward'))));
$sites = '<option value="">' . I18n::msg('routes_all_sites') . '</option>';
foreach (Website::domains() as $name => $_) {
    $sites .= '<option value="' . escape((string) $name) . '">' . escape((string) $name) . '</option>';
}
$post = static fn (string $func, string $inner, string $attrs = ''): string => '<form method="post" action="' . Url::currentBackendPage() . '"' . $attrs . '>' . $csrf->getHiddenField() . '<input type="hidden" name="func" value="' . $func . '">' . $inner . '</form>';

$add = $post('save', '<table class="rex-table"><tbody>'
    . '<tr><th>' . I18n::msg('routes_source_label') . '</th><td><input class="rex-input" name="source" required placeholder="/alte-seite, /alt/*"></td></tr>'
    . '<tr><th><label for="routes-redirect-target">' . I18n::msg('routes_target_label') . '</label></th><td>' . LinkInput::render('target', 'routes-redirect-target', '', null, I18n::msg('routes_redirect_target_placeholder')) . '</td></tr>'
    . '<tr><th>' . I18n::msg('routes_code_label') . '</th><td><select class="rex-input" name="code"><option value="301">' . I18n::msg('routes_code_301') . '</option><option value="308">' . I18n::msg('routes_code_308') . '</option><option value="302">' . I18n::msg('routes_code_302') . '</option><option value="307">' . I18n::msg('routes_code_307') . '</option><option value="303">' . I18n::msg('routes_code_303') . '</option><option value="410">' . I18n::msg('routes_code_410') . '</option></select></td></tr>'
    . '<tr><th>' . I18n::msg('routes_website') . '</th><td><select class="rex-input" name="site">' . $sites . '</select></td></tr>'
    . '<tr><th>' . I18n::msg('routes_expires') . '</th><td><input class="rex-input" type="date" name="expires"></td></tr>'
    . '<tr><th>' . I18n::msg('routes_note') . '</th><td><input class="rex-input" name="note" maxlength="190"> <label><input type="checkbox" name="keep_query" value="1" checked> ' . I18n::msg('routes_keep_query') . '</label></td></tr>'
    . '</tbody></table><p><button class="rex-button" data-variant="primary" type="submit">' . I18n::msg('routes_redirect_add') . '</button></p>');
$tools = $post('test', '<input class="rex-input" name="address" required placeholder="/alte-seite?x=1"> <select class="rex-input" name="site">' . $sites . '</select> <button class="rex-button" type="submit">' . I18n::msg('routes_test') . '</button>')
    . $post('import', '<input type="file" name="csv" accept=".csv,text/csv" required> <button class="rex-button" type="submit">' . I18n::msg('routes_import') . '</button>', ' enctype="multipart/form-data"')
    . '<p><a class="rex-button" href="' . Url::currentBackendPage(['func' => 'export'] + $csrf->getUrlParams()) . '">' . I18n::msg('routes_export') . '</a> <small>source;target;code;site;note;active;expires</small></p>';

$rows = Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' ORDER BY updated DESC, id DESC LIMIT 500');
$list = '<table class="rex-table"><thead><tr><th>' . I18n::msg('routes_source_label') . '</th><th>' . I18n::msg('routes_target_label') . '</th><th>Code</th><th>' . I18n::msg('routes_website') . '</th><th>' . I18n::msg('routes_origin') . '</th><th>' . I18n::msg('routes_hits') . '</th><th></th></tr></thead><tbody>';
foreach ($rows as $r) {
    $list .= '<tr><td><code>' . escape((string) $r['source']) . '</code></td><td>' . escape(410 === (int) $r['code'] ? '–' : (string) $r['target']) . '</td><td>' . (int) $r['code'] . '</td><td>' . escape('' !== $r['site'] ? (string) $r['site'] : I18n::msg('routes_all')) . '</td>'
        . '<td>' . escape((string) $r['origin']) . ('' !== (string) $r['note'] ? '<br><small>' . escape((string) $r['note']) . '</small>' : '') . '</td><td>' . (int) $r['hits'] . '</td>'
        . '<td>' . $post('delete', '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="rex-button" data-size="sm" type="submit">✕</button>') . '</td></tr>';
}
$list .= '</tbody></table>';
foreach (Redirects::codeRules() as $r) {
    $list .= '<p><small>' . I18n::msg('routes_from_code', '') . ' (' . escape((string) $r['note']) . '): <code>' . escape((string) $r['source']) . '</code> → ' . escape((string) $r['target']) . ' (' . $r['code'] . ')</small></p>';
}
$nf = Sql::factory()->getArray('SELECT site, path, hits, last_seen FROM ' . Redirects::TABLE_404 . ' ORDER BY hits DESC, last_seen DESC LIMIT 50');
$log = '<table class="rex-table"><thead><tr><th>' . I18n::msg('routes_address') . '</th><th>' . I18n::msg('routes_website') . '</th><th>' . I18n::msg('routes_hits') . '</th><th>' . I18n::msg('routes_last_seen') . '</th></tr></thead><tbody>';
foreach ($nf as $r) {
    $log .= '<tr><td><code>' . escape((string) $r['path']) . '</code></td><td>' . escape((string) $r['site']) . '</td><td>' . (int) $r['hits'] . '</td><td>' . escape((string) $r['last_seen']) . '</td></tr>';
}
$log .= '</tbody></table><p class="rex-field-note">' . I18n::msg('routes_log404_note') . '</p>';

echo new Section(title: I18n::rawMsg('routes_redirect_new'), body: Html::raw($add))->render();
echo new Section(title: I18n::rawMsg('routes_tools'), body: Html::raw($tools), collapsible: true)->render();
echo new Section(title: I18n::rawMsg('routes_redirects') . ' (' . count($rows) . ')', body: Html::raw($list))->render();
echo new Section(title: I18n::rawMsg('routes_log404'), body: Html::raw($log), collapsible: true)->render();
