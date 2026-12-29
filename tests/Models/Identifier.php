<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Models;

use JsonSerializable;

final readonly class Identifier implements JsonSerializable
{
    public function __construct(private string $value)
    {
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }
}
