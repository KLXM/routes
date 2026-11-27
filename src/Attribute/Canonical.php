<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/** Column: Canonical-Adresse */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Canonical extends MetaColumn
{
    public function role(): string
    {
        return 'canonical';
    }

    public function kind(): string
    {
        return 'text';
    }

    public function defaultLabel(): string
    {
        return 'Canonical-Adresse';
    }
}
