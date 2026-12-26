<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;
use Throwable;
use TinyBlocks\Http\Code;
use TinyBlocks\HttpQuery\ValueKind;

/**
 * Raised when an opaque cursor token cannot be decoded back into its ordering key values.
 *
 * A cursor token is produced by the library and must round-trip through its codec. A token that
 * was truncated, tampered with, or generated elsewhere fails to decode. A token that decodes but
 * carries a value outside the kind declared for its cursor key is rejected the same way, and then
 * carries the rejected cursor key and its kind, so a consumer tells that case apart without reading
 * the message. A token issued for one sort is rejected under another one. The message never carries the
 * token, since its decoded ordering keys may hold personal data.
 */
final class CursorIsInvalid extends InvalidArgumentException implements HttpQueryException
{
    private const string KIND_MISMATCH = 'Cursor token does not match the %s kind for cursor key <%s>.';
    private const string NOT_DECODABLE = 'Cursor token is invalid and could not be decoded.';
    private const string SORT_MISMATCH = 'Cursor token was issued for another sort.';

    private function __construct(
        string $reason,
        private readonly ?string $field = null,
        ?Throwable $previous = null,
        private readonly ?ValueKind $valueKind = null
    ) {
        parent::__construct(message: $reason, code: Code::BAD_REQUEST->value, previous: $previous);
    }

    /**
     * Creates a CursorIsInvalid from the offending token and the optional underlying cause.
     *
     * @param string $token The opaque cursor token that could not be decoded, kept out of the message.
     * @param Throwable|null $previous The underlying decoding failure preserved in the chain, if any.
     * @return CursorIsInvalid The composed exception describing the invalid cursor token.
     */
    public static function from(string $token, ?Throwable $previous = null): CursorIsInvalid
    {
        return new CursorIsInvalid(reason: CursorIsInvalid::NOT_DECODABLE, previous: $previous);
    }

    /**
     * Creates a CursorIsInvalid signaling that a decoded value does not match its cursor key kind.
     *
     * @param ValueKind $kind The value kind declared for the cursor key.
     * @param string $field The cursor key whose value was rejected.
     * @param string $token The opaque cursor token carrying the rejected value, kept out of the message.
     * @return CursorIsInvalid The composed exception carrying the cursor key and its kind.
     */
    public static function kindMismatch(ValueKind $kind, string $field, string $token): CursorIsInvalid
    {
        $template = CursorIsInvalid::KIND_MISMATCH;

        return new CursorIsInvalid(
            reason: sprintf($template, $kind->value, $field),
            field: $field,
            valueKind: $kind
        );
    }

    /**
     * Creates a CursorIsInvalid signaling that the token was issued for another sort.
     *
     * @return CursorIsInvalid The composed exception describing the sort mismatch.
     */
    public static function sortMismatch(): CursorIsInvalid
    {
        return new CursorIsInvalid(reason: CursorIsInvalid::SORT_MISMATCH);
    }

    /**
     * Returns the cursor key whose value broke its declared kind.
     *
     * @return string|null The rejected cursor key, or null when the token failed for another reason.
     */
    public function field(): ?string
    {
        return $this->field;
    }

    /**
     * Returns the value kind the rejected cursor key declares.
     *
     * @return ValueKind|null The kind the value had to match, or null when the token failed for another reason.
     */
    public function valueKind(): ?ValueKind
    {
        return $this->valueKind;
    }
}
