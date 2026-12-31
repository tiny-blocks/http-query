<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\Collection\Collection;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\SqlClause;
use TinyBlocks\HttpQuery\LogicalOperator;

final class Fragments extends Collection
{
    public static function fromClauses(SqlClause ...$clauses): Fragments
    {
        return Fragments::createFrom(elements: array_map(
            static fn(SqlClause $clause): Fragment => Fragment::of(
                sql: $clause->isEmpty() ? '' : $clause->sql(),
                parameters: $clause->parameters()
            ),
            $clauses
        ));
    }

    public function joinedBy(LogicalOperator $operator): Fragment
    {
        $template = ' %s ';
        $separator = sprintf($template, $operator->sqlKeyword());
        $parameters = [];
        $predicates = [];
        $placeholders = Placeholders::none();

        foreach ($this as $fragment) {
            $distinct = $placeholders->claim(fragment: $fragment);
            $parameters[] = $distinct->parameters();
            $predicates[] = $distinct->sql();
        }

        return Fragment::of(
            sql: implode($separator, array_diff($predicates, [''])),
            parameters: array_merge(...$parameters)
        );
    }

    public function groupedBy(LogicalOperator $operator): Fragment
    {
        $present = $this->filter(predicates: static fn(Fragment $fragment): bool => $fragment->sql() !== '');
        $joined = $present->joinedBy(operator: $operator);
        $template = $present->count() > 1 ? '(%s)' : '%s';

        return Fragment::of(sql: sprintf($template, $joined->sql()), parameters: $joined->parameters());
    }
}
