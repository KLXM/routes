<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Redaxo\Core\Translation\I18n;

/** Column: title for search engines */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Title extends MetaColumn
{
    public function role(): string
    {
        return 'title';
    }

    public function kind(): string
    {
        return 'text';
    }

    public function defaultLabel(): string
    {
        return I18n::msg('routes_column_title');
    }
}
