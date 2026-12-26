<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Internal\Clause\Fragments;

final readonly class FilterRenderer
{
    private function __construct(private ComparisonRenderer $comparisons)
    {
    }

    public static function from(FilterColumns $columns, OperatorRenderer ...$renderers): FilterRenderer
    {
        return new FilterRenderer(comparisons: ComparisonRenderer::from($columns, ...$renderers));
    }

    public function render(Filter $filter, int $offset): Fragment
    {
        return match (true) {
            $filter instanceof Group      => $this->fragments(offset: $offset, filters: $filter->filters())
                ->groupedBy(operator: $filter->operator()),
            $filter instanceof Comparison => $this->comparisons->render(offset: $offset, comparison: $filter)
        };
    }

    public function fragments(int $offset, array $filters): Fragments
    {
        $fragments = [];

        foreach ($filters as $filter) {
            $fragment = $this->render(filter: $filter, offset: $offset);
            $offset += count($fragment->parameters());
            $fragments[] = $fragment;
        }

        return Fragments::createFrom(elements: $fragments);
    }
}
