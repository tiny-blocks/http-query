<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

final class Iso8601
{
    private const string PATTERN = '/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})'
        . '(?:[T ](?:[01]\d|2[0-3])(?::[0-5]\d){2}(?:\.\d{1,9})?(?:Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))?)?$/D';
    private const array BOUNDARY_YEARS = ['0001', '9999'];

    private function __construct()
    {
    }

    public static function isValid(string $value): bool
    {
        if (
            preg_match(Iso8601::PATTERN, $value, $date) !== 1
            || !checkdate((int)$date['month'], (int)$date['day'], (int)$date['year'])
        ) {
            return false;
        }

        return !in_array($date['year'], Iso8601::BOUNDARY_YEARS, true)
            || BoundaryInstant::from(value: $value)->isRepresentable();
    }
}
