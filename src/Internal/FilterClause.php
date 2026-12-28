<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Internal\Clause\Placeholder;
use TinyBlocks\HttpQuery\Operator;

final readonly class FilterClause
{
    private const array TEMPLATES = [
        Operator::IN->value                    => '%s IN (%s)',
        Operator::EQUAL->value                 => '%s = %s',
        Operator::NOT_IN->value                => '%s NOT IN (%s)',
        Operator::LESS_THAN->value             => '%s < %s',
        Operator::NOT_EQUAL->value             => '%s <> %s',
        Operator::STARTS_WITH->value           => '%s LIKE %s ESCAPE \'!\'',
        Operator::GREATER_THAN->value          => '%s > %s',
        Operator::LESS_THAN_OR_EQUAL->value    => '%s <= %s',
        Operator::GREATER_THAN_OR_EQUAL->value => '%s >= %s'
    ];

    private const array EMPTY_LISTS = [Operator::IN->value => '1 = 0', Operator::NOT_IN->value => '1 = 1'];

    public static function from(FilterColumn $column, int $offset, Comparison $comparison): Fragment
    {
        $operator = $comparison->operator();
        $withoutValues = (self::EMPTY_LISTS[$operator->value] ?? null);

        if ($comparison->values() === [] && !is_null($withoutValues)) {
            return Fragment::of(sql: $withoutValues, parameters: []);
        }

        $compared = $comparison->hasOperator(operator: Operator::STARTS_WITH)
            ? array_map(AnchoredPrefix::from(...), $comparison->values())
            : $comparison->values();

        $parameters = [];
        $bindings = [];

        foreach ($compared as $index => $comparedValue) {
            $placeholder = Placeholder::filter(position: ($offset + $index));
            $parameters[$placeholder->name] = $column->normalize(value: $comparedValue);
            $bindings[] = $placeholder->boundTo(column: $column);
        }

        $template = self::TEMPLATES[$operator->value];
        $argument = $operator->isMultiValued() ? implode(', ', $bindings) : $bindings[0];
        $sql = sprintf($template, $column->column(), $argument);

        return Fragment::of(sql: $sql, parameters: $parameters);
    }
}
