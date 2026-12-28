<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\FilterFieldNotAllowed;

final readonly class AllowedFilters
{
    private function __construct(private array $rules)
    {
    }

    public static function createFromEmpty(): AllowedFilters
    {
        return new AllowedFilters(rules: []);
    }

    public function with(string $field, AcceptedValues $values, array $operators): AllowedFilters
    {
        $rule = AllowedField::from(field: $field, values: $values, operators: $operators);

        return new AllowedFilters(rules: ($this->rules + [$field => $rule]));
    }

    public function permit(Comparison $comparison): Comparison
    {
        $rule = ($this->rules[$comparison->field()] ?? null);

        if (!$rule instanceof AllowedField) {
            throw FilterFieldNotAllowed::from(field: $comparison->field());
        }

        return $rule->permit(comparison: $comparison);
    }
}
