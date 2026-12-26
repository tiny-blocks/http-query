<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Direction;

enum NullOrder: string
{
    case LOWEST = 'lowest';
    case HIGHEST = 'highest';

    public function comesFirst(Direction $direction): bool
    {
        return match ($this) {
            NullOrder::LOWEST  => $direction === Direction::ASCENDING,
            NullOrder::HIGHEST => $direction === Direction::DESCENDING
        };
    }
}
