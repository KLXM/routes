<?php

namespace Klxm\Routes\Attribute;

use Attribute;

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
        return 'Nicht indexieren';
    }
}
