<?php

use Klxm\Routes\Redirects;
use Klxm\Routes\Site;
use Klxm\Routes\Sites;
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
                    Redirects::save(['source' => Request::post('source', 'string', ''), 'target' => Request::post('target', 'string', ''), 'code' => Request::post('code', 'int', 301),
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
                    $r = is_uploaded_file($file) ? Redirects::import((string) file_get_contents($file)) : ['saved' => 0, 'errors' => ['Keine Datei.']];
                    echo Message::info($r['saved'] . ' Weiterleitungen übernommen.' . ([] !== $r['errors'] ? '<br>' . implode('<br>', array_map('Redaxo\Core\View\escape', $r['errors'])) : ''));
                    break;
                case 'test':
                    $hit = Redirects::explain(Request::post('address', 'string', ''), Request::post('site', 'string', '') ?: Site::MAIN);
                    $test = null === $hit ? 'Keine Weiterleitung greift.' : 'Greift: ' . $hit['rule']['source'] . ' → ' . (410 === $hit['code'] ? 'gelöscht (410)' : $hit['location']) . ' (' . $hit['code'] . ')';
                    echo Message::info(escape($test));
                    break;
            }
        } catch (Throwable $e) {
            echo Message::error(escape($e->getMessage()));
        }
    }
}
$sites = '<option value="">alle Websites</option>';
foreach (Sites::all() as $s) {
    $sites .= '<option value="' . escape($s->key) . '">' . escape('' !== $s->name ? $s->name : $s->key) . '</option>';
}
$post = static fn (string $func, string $inner, string $attrs = ''): string => '<form method="post" action="' . Url::currentBackendPage() . '"' . $attrs . '>' . $csrf->getHiddenField() . '<input type="hidden" name="func" value="' . $func . '">' . $inner . '</form>';

$add = $post('save', '<table class="rex-table"><tbody>'
    . '<tr><th>Alte Adresse</th><td><input class="rex-input" name="source" required placeholder="/alte-seite oder /alt/*"></td></tr>'
    . '<tr><th>Ziel</th><td><input class="rex-input" name="target" placeholder="redaxo://12, /pfad, https://… oder media://datei.pdf"></td></tr>'
    . '<tr><th>Art</th><td><select class="rex-input" name="code"><option value="301">301 dauerhaft</option><option value="308">308 dauerhaft (Methode bleibt)</option><option value="302">302 vorübergehend</option><option value="307">307 vorübergehend (Methode bleibt)</option><option value="303">303 siehe andere</option><option value="410">410 gelöscht</option></select></td></tr>'
    . '<tr><th>Website</th><td><select class="rex-input" name="site">' . $sites . '</select></td></tr>'
    . '<tr><th>Gültig bis</th><td><input class="rex-input" type="date" name="expires"></td></tr>'
    . '<tr><th>Notiz</th><td><input class="rex-input" name="note" maxlength="190"> <label><input type="checkbox" name="keep_query" value="1" checked> Parameter übernehmen</label></td></tr>'
    . '</tbody></table><p><button class="rex-button" data-variant="primary" type="submit">Weiterleitung anlegen</button></p>');
$tools = $post('test', '<input class="rex-input" name="address" required placeholder="/alte-seite?x=1"> <select class="rex-input" name="site">' . $sites . '</select> <button class="rex-button" type="submit">Adresse testen</button>')
    . $post('import', '<input type="file" name="csv" accept=".csv,text/csv" required> <button class="rex-button" type="submit">CSV importieren</button>', ' enctype="multipart/form-data"')
    . '<p><a class="rex-button" href="' . Url::currentBackendPage(['func' => 'export'] + $csrf->getUrlParams()) . '">CSV exportieren</a> <small>source;target;code;site;note;active;expires</small></p>';

$rows = Sql::factory()->getArray('SELECT * FROM ' . Redirects::TABLE . ' ORDER BY updated DESC, id DESC LIMIT 500');
$list = '<table class="rex-table"><thead><tr><th>Quelle</th><th>Ziel</th><th>Code</th><th>Website</th><th>Herkunft</th><th>Aufrufe</th><th></th></tr></thead><tbody>';
foreach ($rows as $r) {
    $list .= '<tr><td><code>' . escape((string) $r['source']) . '</code></td><td>' . escape(410 === (int) $r['code'] ? '–' : (string) $r['target']) . '</td><td>' . (int) $r['code'] . '</td><td>' . escape('' !== $r['site'] ? (string) $r['site'] : 'alle') . '</td>'
        . '<td>' . escape((string) $r['origin']) . ('' !== (string) $r['note'] ? '<br><small>' . escape((string) $r['note']) . '</small>' : '') . '</td><td>' . (int) $r['hits'] . '</td>'
        . '<td>' . $post('delete', '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="rex-button" data-size="sm" type="submit">✕</button>') . '</td></tr>';
}
$list .= '</tbody></table>';
foreach (Redirects::codeRules() as $r) {
    $list .= '<p><small>Aus dem Code (' . escape((string) $r['note']) . '): <code>' . escape((string) $r['source']) . '</code> → ' . escape((string) $r['target']) . ' (' . $r['code'] . ')</small></p>';
}
$nf = Sql::factory()->getArray('SELECT site, path, hits, last_seen FROM ' . Redirects::TABLE_404 . ' ORDER BY hits DESC, last_seen DESC LIMIT 50');
$log = '<table class="rex-table"><thead><tr><th>Adresse</th><th>Website</th><th>Aufrufe</th><th>Zuletzt</th></tr></thead><tbody>';
foreach ($nf as $r) {
    $log .= '<tr><td><code>' . escape((string) $r['path']) . '</code></td><td>' . escape((string) $r['site']) . '</td><td>' . (int) $r['hits'] . '</td><td>' . escape((string) $r['last_seen']) . '</td></tr>';
}
$log .= '</tbody></table><p class="rex-field-note">Ohne IP-Adresse und Referrer. Angriffs-Scans (/.env, /wp-…, Dateien) werden nicht gezählt.</p>';

echo new Section(title: 'Neue Weiterleitung', body: Html::raw($add))->render();
echo new Section(title: 'Testen, Import und Export', body: Html::raw($tools), collapsible: true)->render();
echo new Section(title: 'Weiterleitungen (' . count($rows) . ')', body: Html::raw($list))->render();
echo new Section(title: 'Nicht gefunden (404)', body: Html::raw($log), collapsible: true)->render();
