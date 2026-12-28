<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Comparison;

final readonly class FilterComparison implements FilterTerm
{
    public function read(int $depth, Scanner $scanner): Comparison
    {
        $field = $scanner->unreserved();
        $operator = $scanner->operator();

        if (!$scanner->advances(character: '(')) {
            return Comparison::of(field: $field, values: [$scanner->value()], operator: $operator);
        }

        $values = [];

        do {
            $values[] = $scanner->value();
        } while ($scanner->advances(character: ','));

        if (!$scanner->advances(character: ')') || (count($values) > 1 && !$operator->isMultiValued())) {
            throw $scanner->failure();
        }

        return Comparison::of(field: $field, values: $values, operator: $operator);
    }
}
