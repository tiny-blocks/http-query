<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\LogicalOperator;

final readonly class FilterSequence implements FilterTerm
{
    private function __construct(private FilterTerm $term, private LogicalOperator $connective)
    {
    }

    public static function disjunction(): FilterSequence
    {
        $conjunction = new FilterSequence(term: new FilterConstraint(), connective: LogicalOperator::AND);

        return new FilterSequence(term: $conjunction, connective: LogicalOperator::OR);
    }

    public function read(int $depth, Scanner $scanner): Filter
    {
        $filters = [];

        do {
            $filters[] = $this->term->read(depth: $depth, scanner: $scanner);
        } while ($scanner->joins(connective: $this->connective));

        return count($filters) === 1 ? $filters[0] : Group::of(filters: $filters, operator: $this->connective);
    }
}
