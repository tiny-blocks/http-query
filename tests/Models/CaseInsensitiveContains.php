<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Models;

use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

final readonly class CaseInsensitiveContains implements OperatorRenderer
{
    public function render(FilterColumn $column, int $offset, Comparison $comparison): Fragment
    {
        $nameTemplate = 'filter_%d';
        $bindingTemplate = $column->binding();
        $containsTemplate = '%%%s%%';
        $predicateTemplate = 'LOWER(%s) LIKE LOWER(%s)';
        $placeholderTemplate = ':%s';

        $name = sprintf($nameTemplate, $offset);
        $bind = sprintf($bindingTemplate, sprintf($placeholderTemplate, $name));

        return Fragment::of(
            sql: sprintf($predicateTemplate, $column->column(), $bind),
            parameters: [$name => sprintf($containsTemplate, $comparison->firstValue())]
        );
    }

    public function supports(Operator $operator): bool
    {
        return $operator === Operator::EQUAL;
    }
}
