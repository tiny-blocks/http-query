<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\FilterOperatorNotAllowed;

final readonly class AllowedField
{
    private function __construct(private string $field, private AcceptedValues $values, private array $operators)
    {
    }

    public static function from(string $field, AcceptedValues $values, array $operators): AllowedField
    {
        return new AllowedField(field: $field, values: $values, operators: $operators);
    }

    public function permit(Comparison $comparison): Comparison
    {
        if (!in_array($comparison->operator(), $this->operators, true)) {
            throw FilterOperatorNotAllowed::from(field: $this->field, operator: $comparison->operator());
        }

        foreach ($comparison->values() as $value) {
            $this->values->permit(field: $this->field, value: $value);
        }

        return $comparison;
    }
}
