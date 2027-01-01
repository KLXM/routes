<?php

use Klxm\Routes\Backend\DomainNav;
use Klxm\Routes\Settings;
use Redaxo\Core\Form\Form;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

[$name, $domain] = DomainNav::current();
echo DomainNav::render($name);
$settings = clone Settings::of($domain);
$fixed = Settings::fixed($name);
$form = new Form($settings, name: 'routes_domain', title: escape($name), disabled: $fixed ? array_keys(get_object_vars($settings)) : []);
if ($fixed) {
    echo Message::info(I18n::msg('routes_domain_fixed'));
} elseif ($form->handleRequest()) {
    Settings::save($name, $settings);
    echo Message::success(I18n::msg('routes_saved'));
}
echo $form->render();
