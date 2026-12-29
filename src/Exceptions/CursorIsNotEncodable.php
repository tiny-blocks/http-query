<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use JsonException;
use LogicException;

/**
 * Raised when an ordering key value cannot be written in a cursor token.
 *
 * A cursor token carries its ordering key values as JSON, which has no form for INF, NAN, or a text that is not
 * valid UTF-8, such as a binary identifier. Each value is a single one, so a list and an object, such as a
 * DateTimeImmutable, are refused too, as is a text with a null byte. The endpoint chose the value, so the code
 * is 0. The message never carries the value, since an ordering key may hold personal data.
 */
final class CursorIsNotEncodable extends LogicException implements HttpQueryException
{
    private const string NULL_BYTE = 'Cursor key value has a null byte, which the cursor refuses when it is read back.';
    private const string NOT_SINGLE = 'Cursor key value of type <%s> is not written as a single value.';
    private const string REASON_TEMPLATE = 'Cursor key values cannot be encoded as JSON: %s.';

    private function __construct(string $reason, ?JsonException $previous)
    {
        parent::__construct(message: $reason, previous: $previous);
    }

    /**
     * Creates a CursorIsNotEncodable from the failure of the JSON encoder.
     *
     * @param JsonException $exception The failure raised by the JSON encoder, kept as the previous throwable.
     * @return CursorIsNotEncodable The composed exception describing the values that cannot be encoded.
     */
    public static function from(JsonException $exception): CursorIsNotEncodable
    {
        $template = CursorIsNotEncodable::REASON_TEMPLATE;

        return new CursorIsNotEncodable(reason: sprintf($template, $exception->getMessage()), previous: $exception);
    }

    /**
     * Creates a CursorIsNotEncodable from the type of the value that JSON writes as a list or an object.
     *
     * @param string $type The type of the value, the value kept out of the message.
     * @return CursorIsNotEncodable The composed exception describing the type that cannot be a cursor key.
     */
    public static function fromType(string $type): CursorIsNotEncodable
    {
        $template = CursorIsNotEncodable::NOT_SINGLE;

        return new CursorIsNotEncodable(reason: sprintf($template, $type), previous: null);
    }

    /**
     * Creates a CursorIsNotEncodable from a text with a null byte.
     *
     * @return CursorIsNotEncodable The composed exception describing the text that cannot be a cursor key.
     */
    public static function fromNullByte(): CursorIsNotEncodable
    {
        return new CursorIsNotEncodable(reason: CursorIsNotEncodable::NULL_BYTE, previous: null);
    }
}
