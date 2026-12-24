<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\Time\Instant;

final readonly class ChangePosition
{
    private function __construct(private int|string $id, private string $changedAt)
    {
    }

    public static function from(int|string $id, string $changedAt): ChangePosition
    {
        return new ChangePosition(id: $id, changedAt: $changedAt);
    }

    public function toToken(): Token
    {
        return Token::fromKeys(keys: [$this->changedAt, $this->id]);
    }

    public function isBefore(Instant $moment): bool
    {
        return Instant::fromString(value: $this->changedAt)->isBefore(other: $moment);
    }
}
