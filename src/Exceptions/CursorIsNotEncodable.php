<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use JsonException;
use LogicException;

/**
 * Raised when an ordering key value cannot be written in a cursor token.
 *
 * A cursor token carries its ordering key values as JSON, which has no form for INF, NAN, or a text that is
 * not valid UTF-8, such as a binary identifier. The endpoint chose the value, so the code is 0. The message
 * never carries the value, since an ordering key may hold personal data.
 */
final class CursorIsNotEncodable extends LogicException implements HttpQueryException
{
    private const string REASON_TEMPLATE = 'Cursor key values cannot be encoded as JSON: %s.';

    private function __construct(JsonException $previous)
    {
        $template = CursorIsNotEncodable::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $previous->getMessage()), previous: $previous);
    }

    /**
     * Creates a CursorIsNotEncodable from the failure of the JSON encoder.
     *
     * @param JsonException $exception The failure raised by the JSON encoder, kept as the previous throwable.
     * @return CursorIsNotEncodable The composed exception describing the values that cannot be encoded.
     */
    public static function from(JsonException $exception): CursorIsNotEncodable
    {
        return new CursorIsNotEncodable(previous: $exception);
    }
}
