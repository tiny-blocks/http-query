<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use Closure;
use TinyBlocks\HttpQuery\Internal\Limit;

final readonly class PageEnd
{
    private function __construct(private mixed $row, private Limit $limit, private int $position)
    {
    }

    public static function from(iterable $items, Limit $limit): PageEnd
    {
        $row = null;
        $position = 0;

        foreach ($items as $row) {
            $position++;

            if ($limit->isReachedBy(count: $position)) {
                break;
            }
        }

        return new PageEnd(row: $row, limit: $limit, position: $position);
    }

    public function isFull(): bool
    {
        return $this->limit->isReachedBy(count: $this->position);
    }

    public function isEmpty(): bool
    {
        return $this->position === 0;
    }

    public function toPosition(Closure $keysOf): ChangePosition
    {
        $row = $this->row;
        [$changedAt, $id] = $keysOf($row);

        return ChangePosition::from(id: $id, changedAt: $changedAt);
    }
}
