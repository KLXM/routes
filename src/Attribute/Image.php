<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Redaxo\Core\Translation\I18n;

/** Column: image for social networks */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Image extends MetaColumn
{
    public function role(): string
    {
        return 'image';
    }

    public function kind(): string
    {
        return 'media';
    }

    public function defaultLabel(): string
    {
        return I18n::msg('routes_column_image');
    }
}
