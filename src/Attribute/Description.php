<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Redaxo\Core\Translation\I18n;

/** Column: description for search engines */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Description extends MetaColumn
{
    public function role(): string
    {
        return 'description';
    }

    public function kind(): string
    {
        return 'textarea';
    }

    public function defaultLabel(): string
    {
        return I18n::msg('routes_column_description');
    }
}
