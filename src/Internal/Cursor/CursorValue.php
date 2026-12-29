<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\ValueKind;
use TinyBlocks\Time\Instant;
use TinyBlocks\Time\Precision;

final readonly class CursorValue
{
    private const array FLAGS = ['0', '1'];
    private const array STORED_OFFSETS = ['/(?<=\d) (?=[+-]\d{2}(?::\d{2})?$)/D', '/(:\d{2}(?:\.\d+)?[+-]\d{2})$/D'];
    private const array COMPLETE_OFFSETS = ['', '$1:00'];

    private function __construct(private mixed $value)
    {
    }

    public static function from(mixed $value): CursorValue
    {
        return new CursorValue(value: $value);
    }

    public function fits(ValueKind $kind): bool
    {
        if (!is_string($this->value) && !is_int($this->value)) {
            return match (true) {
                is_bool($this->value)  => $kind === ValueKind::BOOLEAN,
                is_float($this->value) => $kind === ValueKind::DECIMAL && is_finite($this->value),
                default                => is_null($this->value)
            };
        }

        $text = (string)$this->value;

        return match ($kind) {
            ValueKind::STRING   => true,
            ValueKind::BOOLEAN  => in_array($text, self::FLAGS, true),
            ValueKind::DATETIME => $kind->matches(
                value: (string)preg_replace(self::STORED_OFFSETS, self::COMPLETE_OFFSETS, $text)
            ),
            default             => $kind->matches(value: $text)
        };
    }

    public function encodable(): mixed
    {
        $value = $this->value instanceof Instant
            ? str_replace('.000000', '', $this->value->toIso8601(precision: Precision::Microseconds))
            : $this->value;

        [$written] = is_object($value)
            ? CursorCodec::decode(token: CursorCodec::encode(payload: [$value]))
            : [$value];

        return match (true) {
            is_array($written)                                 => throw CursorIsNotEncodable::fromType(
                type: get_debug_type($value)
            ),
            !CursorValue::from(value: $written)->isBindable() => throw CursorIsNotEncodable::fromNullByte(),
            default                                            => $written
        };
    }

    public function isBindable(): bool
    {
        return is_string($this->value) ? !str_contains($this->value, "\0") : !is_array($this->value);
    }
}
