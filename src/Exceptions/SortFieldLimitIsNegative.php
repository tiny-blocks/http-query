<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a schema is given a negative maximum number of client sort fields.
 *
 * The maximum must be greater than or equal to 0, where 0 refuses every client sort.
 */
final class SortFieldLimitIsNegative extends InvalidArgumentException implements HttpQueryException
{
    private const string REASON_TEMPLATE = 'Maximum of sort fields <%d> must be greater than or equal to 0.';

    private function __construct(int $maximum)
    {
        $template = SortFieldLimitIsNegative::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $maximum));
    }

    /**
     * Creates a SortFieldLimitIsNegative from the offending maximum.
     *
     * @param int $maximum The maximum number of client sort fields that fell below 0.
     * @return SortFieldLimitIsNegative The composed exception describing the negative maximum.
     */
    public static function from(int $maximum): SortFieldLimitIsNegative
    {
        return new SortFieldLimitIsNegative(maximum: $maximum);
    }
}
