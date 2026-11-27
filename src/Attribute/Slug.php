<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Redaxo\Core\Translation\I18n;

/**
 * Column the address is created from – or a pattern with columns, also of related tables ({@see Join}) and per
 * language (`title_{lang}`): `#[Slug(pattern: '{category.name}/{title}')]`.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Slug extends MetaColumn
{
    /**
     * @param bool $withId append the ID („titel-12“): stable if the title is not unique
     * @param string $pattern address from several columns: {column}, {alias.column}, {id}; „/“ makes levels
     */
    public function __construct(
        string $column = '',
        public bool $withId = false,
        ?string $label = null,
        bool $editable = true,
        public string $pattern = '',
    ) {
        parent::__construct($column, $label, $editable);
    }

    public function role(): string
    {
        return 'slug';
    }

    public function kind(): string
    {
        return 'text';
    }

    public function defaultLabel(): string
    {
        return I18n::msg('routes_column_slug');
    }
}
