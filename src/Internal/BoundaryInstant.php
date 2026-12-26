<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use DateTimeImmutable;
use DateTimeZone;

final readonly class BoundaryInstant
{
    private const string LATEST = '9999-12-31T23:59:59.999999Z';
    private const string EARLIEST = '0001-01-01T00:00:00Z';

    private function __construct(private DateTimeImmutable $instant)
    {
    }

    public static function from(string $value): BoundaryInstant
    {
        return new BoundaryInstant(
            instant: new DateTimeImmutable(datetime: $value, timezone: new DateTimeZone(timezone: 'UTC'))
        );
    }

    public function isRepresentable(): bool
    {
        return $this->instant >= new DateTimeImmutable(datetime: self::EARLIEST)
            && $this->instant <= new DateTimeImmutable(datetime: self::LATEST);
    }
}
