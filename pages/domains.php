<?php

use Klxm\Routes\Settings;
use Klxm\Routes\Website;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Form;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$domains = Website::domains();
$name = Request::get('domain', 'string', (string) array_key_first($domains));
if (!isset($domains[$name])) {
    $name = (string) array_key_first($domains);
}
if (count($domains) > 1) {
    $nav = '';
    foreach ($domains as $key => $_) {
        $nav .= '<a class="rex-button" data-size="sm"' . ($key === $name ? ' data-variant="primary"' : '') . ' href="' . Url::currentBackendPage(['domain' => $key]) . '">' . escape((string) $key) . '</a> ';
    }
    echo '<p>' . $nav . '</p>';
}
$settings = clone Settings::of($domains[$name]);
$fixed = Settings::fixed($name);
$form = new Form($settings, name: 'routes_domain', title: escape($name), disabled: $fixed ? array_keys(get_object_vars($settings)) : []);
if ($fixed) {
    echo Message::info(I18n::msg('routes_domain_fixed'));
} elseif ($form->handleRequest()) {
    Settings::save($name, $settings);
    echo Message::success(I18n::msg('routes_saved'));
}
echo $form->render();
