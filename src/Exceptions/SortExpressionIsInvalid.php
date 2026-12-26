<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Code;

/**
 * Raised when a sort expression cannot be parsed into the ordering, or orders by too much.
 *
 * Each field is comma-separated and may carry a leading minus for descending order, so an empty
 * field or a field that carries reserved characters fails to parse. A client sort that repeats a field,
 * or that carries more fields than the schema allows, is rejected as well.
 *
 * The code is 400 when the request carries the expression, and 0 when the server code sets it.
 */
final class SortExpressionIsInvalid extends InvalidArgumentException implements HttpQueryException
{
    private const string MALFORMED = 'Sort must be a single comma-separated expression.';
    private const string NOT_PARSABLE = 'Sort expression <%s> is invalid and could not be parsed.';
    private const string FIELD_REPEATED = 'Sort field <%s> is repeated.';
    private const string TOO_MANY_FIELDS = 'Sort must carry at most %d fields, but <%d> were given.';

    private function __construct(int $code, string $reason)
    {
        parent::__construct(message: $reason, code: $code);
    }

    /**
     * Creates a SortExpressionIsInvalid from the offending expression.
     *
     * @param string $expression The sort expression that failed to parse.
     * @return SortExpressionIsInvalid The composed exception describing the invalid expression.
     */
    public static function from(string $expression): SortExpressionIsInvalid
    {
        $template = SortExpressionIsInvalid::NOT_PARSABLE;

        return new SortExpressionIsInvalid(code: 0, reason: sprintf($template, $expression));
    }

    /**
     * Creates a SortExpressionIsInvalid signaling that the request carries the sort in array form.
     *
     * @return SortExpressionIsInvalid The composed exception, carrying the code 400 since only a request raises it.
     */
    public static function malformed(): SortExpressionIsInvalid
    {
        return new SortExpressionIsInvalid(code: Code::BAD_REQUEST->value, reason: SortExpressionIsInvalid::MALFORMED);
    }

    /**
     * Creates a SortExpressionIsInvalid signaling that a client sort orders by the same field twice.
     *
     * @param string $field The repeated field.
     * @return SortExpressionIsInvalid The composed exception, carrying the code 400 since only a request raises it.
     */
    public static function fieldRepeated(string $field): SortExpressionIsInvalid
    {
        $template = SortExpressionIsInvalid::FIELD_REPEATED;

        return new SortExpressionIsInvalid(code: Code::BAD_REQUEST->value, reason: sprintf($template, $field));
    }

    /**
     * Creates a SortExpressionIsInvalid signaling that a client sort carries more fields than allowed.
     *
     * @param int $count The number of fields the client sort carries.
     * @param int $maximum The maximum number of fields allowed by the schema.
     * @return SortExpressionIsInvalid The composed exception, carrying the code 400 since only a request raises it.
     */
    public static function tooManyFields(int $count, int $maximum): SortExpressionIsInvalid
    {
        $template = SortExpressionIsInvalid::TOO_MANY_FIELDS;

        return new SortExpressionIsInvalid(
            code: Code::BAD_REQUEST->value,
            reason: sprintf($template, $maximum, $count)
        );
    }

    /**
     * Returns the same failure attributed to the request, carrying the code 400.
     *
     * @return SortExpressionIsInvalid A new exception with the same message and the code 400.
     */
    public function causedByRequest(): SortExpressionIsInvalid
    {
        return new SortExpressionIsInvalid(code: Code::BAD_REQUEST->value, reason: $this->getMessage());
    }
}
