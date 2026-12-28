<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Models;

use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

final readonly class ConstantOperatorRenderer implements OperatorRenderer
{
    private function __construct(private Fragment $fragment, private Operator $operator)
    {
    }

    public static function from(Fragment $fragment, Operator $operator): ConstantOperatorRenderer
    {
        return new ConstantOperatorRenderer(fragment: $fragment, operator: $operator);
    }

    public function render(FilterColumn $column, int $offset, Comparison $comparison): Fragment
    {
        return $this->fragment;
    }

    public function supports(Operator $operator): bool
    {
        return $operator === $this->operator;
    }
}
