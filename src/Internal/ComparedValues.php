<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\FilterValueCountIsInvalid;
use TinyBlocks\HttpQuery\Operator;

final readonly class ComparedValues
{
    private function __construct(private Comparison $comparison)
    {
    }

    public static function of(Comparison $comparison): ComparedValues
    {
        $count = count($comparison->values());
        $operator = $comparison->operator();

        if ($count !== 1 && !$operator->isMultiValued()) {
            throw FilterValueCountIsInvalid::from(count: $count, field: $comparison->field(), operator: $operator);
        }

        return new ComparedValues(comparison: $comparison);
    }

    /**
     * @return list<string>
     */
    public function toArray(): array
    {
        return $this->comparison->hasOperator(operator: Operator::STARTS_WITH)
            ? array_map(AnchoredPrefix::from(...), $this->comparison->values())
            : $this->comparison->values();
    }
}
