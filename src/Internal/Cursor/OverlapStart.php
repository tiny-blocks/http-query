<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use Closure;
use TinyBlocks\Time\Instant;

final readonly class OverlapStart
{
    private function __construct(private Instant $moment, private int|string $lowestId)
    {
    }

    public static function from(Instant $moment, int|string $lowestId): OverlapStart
    {
        return new OverlapStart(moment: $moment, lowestId: $lowestId);
    }

    public function positionAfter(PageEnd $page, Closure $keysOf): ChangePosition
    {
        $start = ChangePosition::from(id: $this->lowestId, changedAt: $this->moment->toDatabaseText());

        if ($page->isEmpty()) {
            return $start;
        }

        $last = $page->toPosition(keysOf: $keysOf);

        return $last->isBefore(moment: $this->moment) ? $last : $start;
    }
}
