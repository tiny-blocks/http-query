<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Collection\Collection;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;

final readonly class FilterRenderer
{
    /**
     * @param Collection<OperatorRenderer> $renderers
     */
    private function __construct(private FilterColumns $columns, private Collection $renderers)
    {
    }

    public static function from(FilterColumns $columns, OperatorRenderer ...$renderers): FilterRenderer
    {
        /** @var Collection<OperatorRenderer> $operatorRenderers */
        $operatorRenderers = Collection::createFrom(elements: $renderers);

        return new FilterRenderer(columns: $columns, renderers: $operatorRenderers);
    }

    private function group(Group $group, int $offset): Fragment
    {
        $parameters = [];
        $parts = [];

        foreach ($group->filters() as $child) {
            $fragment = $this->render(filter: $child, offset: ($offset + count($parameters)));

            if ($fragment->sql() === '') {
                continue;
            }

            $parts[] = $fragment->sql();
            $parameters = [...$parameters, ...$fragment->parameters()];
        }

        if ($parts === []) {
            return Fragment::of(sql: '', parameters: []);
        }

        $template = '(%s)';
        $connectiveTemplate = ' %s ';
        $connective = sprintf($connectiveTemplate, $group->operator()->sqlKeyword());
        $sql = count($parts) === 1 ? $parts[0] : sprintf($template, implode($connective, $parts));

        return Fragment::of(sql: $sql, parameters: $parameters);
    }

    public function render(Filter $filter, int $offset): Fragment
    {
        return match (true) {
            $filter instanceof Group      => $this->group(group: $filter, offset: $offset),
            $filter instanceof Comparison => $this->comparison(offset: $offset, comparison: $filter)
        };
    }

    public function comparison(int $offset, Comparison $comparison): Fragment
    {
        $column = $this->columns->for(field: $comparison->field());
        $renderer = $this->renderers->findBy(
            predicates: static fn(OperatorRenderer $renderer): bool => $renderer->supports(
                operator: $comparison->operator()
            )
        );

        return is_null($renderer)
            ? FilterClause::from(column: $column, offset: $offset, comparison: $comparison)
            : $renderer->render(column: $column, offset: $offset, comparison: $comparison);
    }
}
