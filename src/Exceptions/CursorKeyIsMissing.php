<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use LogicException;

/**
 * Raised when a row has no field of the sort, so its cursor cannot be written.
 *
 * The next cursor is read from the last row of the page, and without one of its values the next page would repeat
 * or lose rows. The query of the endpoint chose the fields of the row, so the code is 0.
 */
final class CursorKeyIsMissing extends LogicException implements HttpQueryException
{
    private const string REASON_TEMPLATE = 'Sort field <%s> is missing in the row, so the query must select it.';

    private function __construct(string $field)
    {
        $template = CursorKeyIsMissing::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $field));
    }

    /**
     * Creates a CursorKeyIsMissing from the field that the row does not have.
     *
     * @param string $field The field of the sort that is missing in the row.
     * @return CursorKeyIsMissing The composed exception describing the missing field.
     */
    public static function from(string $field): CursorKeyIsMissing
    {
        return new CursorKeyIsMissing(field: $field);
    }
}
