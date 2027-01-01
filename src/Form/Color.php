<?php

namespace Klxm\Routes\Form;

use Attribute;
use Override;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\InvalidValueException;
use Redaxo\Core\Form\ValueType;
use Redaxo\Core\Translation\Translatable;

use function preg_match;
use function strtolower;

/** Color input (`#rrggbb`) for a string property – the core has no color field yet */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Color extends Text
{
    #[Override]
    public function fromRaw(string|array|null $raw, ValueType $type): ?string
    {
        $value = parent::fromRaw($raw, $type);
        if (null === $value || '' === $value) {
            return $value;
        }
        if (1 !== preg_match('~^#[0-9a-f]{6}$~i', $value)) {
            throw new InvalidValueException(new Translatable('routes_color_invalid'));
        }

        return strtolower($value);
    }

    #[Override]
    protected function inputType(): string
    {
        return 'color';
    }
}
