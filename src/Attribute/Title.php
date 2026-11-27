<?php

namespace Klxm\Routes\Attribute;

use Attribute;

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
        return 'Titel für Suchmaschinen';
    }
}
