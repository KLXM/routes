<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Redaxo\Core\Translation\I18n;

/** Column: Nicht indexieren */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Noindex extends MetaColumn
{
    public function role(): string
    {
        return 'noindex';
    }

    public function kind(): string
    {
        return 'none';
    }

    public function defaultLabel(): string
    {
        return I18n::msg('routes_column_noindex');
    }
}
