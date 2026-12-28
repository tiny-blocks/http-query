<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use DateTimeImmutable;
use DateTimeZone;

final readonly class UtcDateTime
{
    private function __construct(private string $value)
    {
    }

    public static function from(string $value): UtcDateTime
    {
        return new UtcDateTime(value: $value);
    }

    public function toString(): string
    {
        if (!Iso8601::isValid(value: $this->value)) {
            return $this->value;
        }

        $utc = new DateTimeZone(timezone: 'UTC');
        $instant = new DateTimeImmutable(datetime: $this->value, timezone: $utc)->setTimezone($utc);
        preg_match('/\.\d+/', $this->value, $fraction);
        $template = '%s%s';

        return sprintf($template, $instant->format('Y-m-d H:i:s'), ($fraction[0] ?? ''));
    }
}
