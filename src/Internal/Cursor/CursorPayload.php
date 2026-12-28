<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Sort;

final readonly class CursorPayload
{
    private function __construct(private array $keys, private ?string $signature)
    {
    }

    public static function from(array $keys): CursorPayload
    {
        return new CursorPayload(keys: array_values($keys), signature: null);
    }

    public static function decode(string $token): CursorPayload
    {
        $payload = CursorCodec::decode(token: $token);
        $signature = ($payload[0] ?? null);
        $keys = ($payload[1] ?? null);
        $decoded = is_string($signature) && is_array($keys)
            ? new CursorPayload(keys: $keys, signature: $signature)
            : new CursorPayload(keys: $payload, signature: null);

        if (
            !array_is_list($decoded->keys)
            || !array_all($decoded->keys, static fn(mixed $key): bool => CursorValue::from(value: $key)->isBindable())
        ) {
            throw CursorIsInvalid::from(token: $token);
        }

        return $decoded;
    }

    public function keys(): array
    {
        return $this->keys;
    }

    public function encode(): string
    {
        $keys = array_map(static fn(mixed $key): mixed => CursorValue::from(value: $key)->encodable(), $this->keys);

        return CursorCodec::encode(payload: is_null($this->signature) ? $keys : [$this->signature, $keys]);
    }

    public function boundTo(Sort $sort): CursorPayload
    {
        $signature = hash('xxh32', $sort->toExpression());

        if (!is_null($this->signature) && $this->signature !== $signature) {
            throw CursorIsInvalid::sortMismatch();
        }

        return new CursorPayload(keys: $this->keys, signature: $signature);
    }
}
