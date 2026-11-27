<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/** Column: Autor */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Author extends MetaColumn
{
    public function role(): string
    {
        return 'author';
    }

    public function kind(): string
    {
        return 'text';
    }

    public function defaultLabel(): string
    {
        return 'Autor';
    }
}
