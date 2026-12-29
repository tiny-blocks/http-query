<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use LogicException;
use TinyBlocks\HttpQuery\Operator;

/**
 * Raised when a comparison whose operator takes one value is rendered with none or with several.
 *
 * Only a comparison created by the code of the endpoint has another number of values, because a filter of a request
 * with a list after such an operator is refused while it is read. So the code is 0. A custom renderer of the
 * operator receives every value, and decides by itself.
 */
final class FilterValueCountIsInvalid extends LogicException implements HttpQueryException
{
    private const string REASON_TEMPLATE = 'Operator <%s> takes one value for filter field <%s>, but <%d> were given.';

    private function __construct(int $count, string $field, Operator $operator)
    {
        $template = FilterValueCountIsInvalid::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $operator->value, $field, $count));
    }

    /**
     * Creates a FilterValueCountIsInvalid from the number of values, the field, and the operator.
     *
     * @param int $count The number of values given.
     * @param string $field The field of the comparison.
     * @param Operator $operator The operator that takes one value.
     * @return FilterValueCountIsInvalid The composed exception describing the comparison.
     */
    public static function from(int $count, string $field, Operator $operator): FilterValueCountIsInvalid
    {
        return new FilterValueCountIsInvalid(count: $count, field: $field, operator: $operator);
    }
}
