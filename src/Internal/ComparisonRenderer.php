<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Collection\Collection;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;

final readonly class ComparisonRenderer
{
    /**
     * @param Collection<OperatorRenderer> $renderers
     */
    private function __construct(private FilterColumns $columns, private Collection $renderers)
    {
    }

    public static function from(FilterColumns $columns, OperatorRenderer ...$renderers): ComparisonRenderer
    {
        /** @var Collection<OperatorRenderer> $operatorRenderers */
        $operatorRenderers = Collection::createFrom(elements: $renderers);

        return new ComparisonRenderer(columns: $columns, renderers: $operatorRenderers);
    }

    public function render(int $offset, Comparison $comparison): Fragment
    {
        $column = $this->columns->for(field: $comparison->field());
        $renderer = $this->renderers->findBy(
            predicates: static fn(OperatorRenderer $renderer): bool => $renderer->supports($comparison->operator())
        );

        if (is_null($renderer)) {
            return FilterClause::from(column: $column, offset: $offset, comparison: $comparison);
        }

        $rendered = $renderer->render($column, $offset, $comparison);
        $template = $rendered->isEmpty() ? '%s' : '(%s)';

        return Fragment::of(sql: sprintf($template, $rendered->sql()), parameters: $rendered->parameters());
    }
}
