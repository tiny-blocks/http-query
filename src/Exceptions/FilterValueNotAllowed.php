<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Code;
use TinyBlocks\HttpQuery\ValueKind;

/**
 * Raised when an incoming filter compares a value the field does not accept.
 *
 * A value is rejected when it falls outside the permitted set declared for the field, or when it
 * does not match the value kind the field expects. The message names the field and the kind, never the
 * value, since a compared value may hold personal data.
 */
final class FilterValueNotAllowed extends InvalidArgumentException implements HttpQueryException
{
    private const string KIND_MISMATCH = 'Value does not match the %s kind for filter field <%s>.';
    private const string NOT_PERMITTED = 'Value is not permitted for filter field <%s>.';

    private function __construct(private readonly string $field, string $reason)
    {
        parent::__construct(message: $reason, code: Code::BAD_REQUEST->value);
    }

    /**
     * Creates a FilterValueNotAllowed signaling that the value does not match the expected kind.
     *
     * @param ValueKind $kind The value kind the field expects.
     * @param string $field The field whose value was rejected.
     * @param string $value The value that does not match the kind, kept out of the message.
     * @return FilterValueNotAllowed The composed exception describing the kind mismatch.
     */
    public static function kindMismatch(ValueKind $kind, string $field, string $value): FilterValueNotAllowed
    {
        $template = FilterValueNotAllowed::KIND_MISMATCH;

        return new FilterValueNotAllowed(field: $field, reason: sprintf($template, $kind->value, $field));
    }

    /**
     * Creates a FilterValueNotAllowed signaling that the value falls outside the permitted set.
     *
     * @param string $field The field whose value was rejected.
     * @param string $value The value that falls outside the permitted set, kept out of the message.
     * @return FilterValueNotAllowed The composed exception describing the disallowed value.
     */
    public static function notPermitted(string $field, string $value): FilterValueNotAllowed
    {
        $template = FilterValueNotAllowed::NOT_PERMITTED;

        return new FilterValueNotAllowed(field: $field, reason: sprintf($template, $field));
    }

    /**
     * Returns the field whose value was rejected.
     *
     * @return string The field whose value was rejected.
     */
    public function field(): string
    {
        return $this->field;
    }
}
