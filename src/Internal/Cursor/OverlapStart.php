<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use TinyBlocks\Time\Instant;

final readonly class OverlapStart
{
    private const string STORED_FORMAT = 'Y-m-d H:i:s.u';

    private function __construct(private Instant $moment, private int|string $lowestId)
    {
    }

    public static function from(Instant $moment, int|string $lowestId): OverlapStart
    {
        return new OverlapStart(moment: $moment, lowestId: $lowestId);
    }

    public function orEarlier(ChangePosition $position): ChangePosition
    {
        return $position->isBefore(moment: $this->moment) ? $position : $this->toPosition();
    }

    public function toPosition(): ChangePosition
    {
        return ChangePosition::from(
            id: $this->lowestId,
            changedAt: $this->moment->toDateTimeImmutable()->format(self::STORED_FORMAT)
        );
    }
}
