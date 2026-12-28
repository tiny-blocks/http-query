<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\FilterShapeNotSupported;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\LogicalOperator;

enum FilterShape: string
{
    case TREE = 'tree';
    case CONJUNCTION = 'conjunction';

    public function leavesOf(Filter $filter, string $expression): array
    {
        if (!$filter instanceof Group) {
            return [$filter];
        }

        $children = $filter->filters();
        $isAccepted = match ($this) {
            FilterShape::TREE        => true,
            FilterShape::CONJUNCTION => $filter->operator() === LogicalOperator::AND
                && array_all($children, static fn(Filter $child): bool => $child instanceof Comparison)
        };

        if (!$isAccepted) {
            throw FilterShapeNotSupported::from(expression: $expression);
        }

        $leaves = array_map(
            fn(Filter $child): array => $this->leavesOf(filter: $child, expression: $expression),
            $children
        );

        return array_merge(...$leaves);
    }
}
