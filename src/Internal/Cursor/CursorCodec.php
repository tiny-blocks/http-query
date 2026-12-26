<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;

final class CursorCodec
{
    private const string BASE64 = '/^[\w\/+-]++={0,2}$/D';

    private function __construct()
    {
    }

    public static function decode(string $token): array
    {
        $decoded = preg_match(CursorCodec::BASE64, $token) === 1
            ? base64_decode(strtr($token, '-_', '+/'), true)
            : false;
        $payload = $decoded === false ? null : json_decode($decoded, true);

        if (!is_array($payload)) {
            throw CursorIsInvalid::from(token: $token);
        }

        return $payload;
    }

    public static function encode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR)
                |> base64_encode(...)
                |> (static fn(string $encoded): string => strtr($encoded, '+/', '-_'))
                |> (static fn(string $encoded): string => rtrim($encoded, '='));
    }
}
