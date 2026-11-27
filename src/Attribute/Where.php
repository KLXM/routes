<?php

namespace Klxm\Routes\Attribute;

use Attribute;

use function func_num_args;
use function in_array;
use function is_string;

/**
 * Condition for the records that get an address (repeatable, all must apply) – values are passed safely as parameters.
 *
 *     #[Where('status', 1)]
 *     #[Where('type', 'IN', ['news', 'press'])]
 *     #[Where('deleted_at', 'NULL')]
 *     #[Where('event_end', '>=', '{today}')]       // evaluated when the addresses are built (daily cronjob routes_rebuild)
 *
 * Operators: = != <> < <= > >= IN, NOT IN, LIKE, NOT LIKE, NULL, NOT NULL. Placeholders in values: {now} (date and
 * time), {today} (date), {lang} (language ID), {lang_code}. For publishing dates use {@see Published} – it is checked
 * on every request.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class Where
{
    public const array OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'IN', 'NOT IN', 'LIKE', 'NOT LIKE', 'NULL', 'NOT NULL'];

    public string $operator;
    public mixed $value;

    /**
     * @param string $column column of the table (or alias.column of a {@see Join})
     * @param mixed $operatorOrValue operator – or directly the value for „=“
     */
    public function __construct(
        public string $column,
        mixed $operatorOrValue = null,
        mixed $value = null,
    ) {
        $op = is_string($operatorOrValue) ? strtoupper(trim($operatorOrValue)) : null;
        if (null !== $op && in_array($op, self::OPERATORS, true) && (null !== $value || in_array($op, ['NULL', 'NOT NULL'], true) || 3 === func_num_args())) {
            $this->operator = $op;
            $this->value = $value;
        } else {
            $this->operator = '=';
            $this->value = $operatorOrValue;
        }
    }

    /** @param array<string, mixed> $a column, operator, value */
    public static function fromArray(array $a): self
    {
        return new self((string) ($a['column'] ?? ''), (string) ($a['operator'] ?? '='), $a['value'] ?? null);
    }
}
