<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Sort;

final readonly class SubmittedSort
{
    private function __construct(private RawParameter $parameter)
    {
    }

    public static function from(RawParameter $parameter): SubmittedSort
    {
        return new SubmittedSort(parameter: $parameter);
    }

    public function toSort(): Sort
    {
        if ($this->parameter->isNested()) {
            throw SortExpressionIsInvalid::malformed();
        }

        try {
            return Sort::fromExpression(expression: $this->parameter->toString());
        } catch (SortExpressionIsInvalid $failure) {
            throw $failure->causedByRequest();
        }
    }
}
