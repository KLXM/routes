<?php

namespace Klxm\Routes;

use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Field\Textarea;
use Redaxo\Core\Translation\Translatable;

/** Name of the web app in one language of a domain; empty fields take the domain's title */
final class AppLanguage
{
    #[Text(new Translatable('routes_app_name'), maxLength: 80)]
    public string $name = '';

    #[Text(new Translatable('routes_app_short'), note: new Translatable('routes_app_short_note'), maxLength: 20)]
    public string $shortName = '';

    #[Textarea(new Translatable('routes_app_description'), rows: 2)]
    public string $description = '';
}
