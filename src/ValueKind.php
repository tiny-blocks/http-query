<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery;

use TinyBlocks\HttpQuery\Internal\DecimalInteger;
use TinyBlocks\Time\DateTimeText;

/**
 * Kind a filter value or a cursor value is validated against, backed by its canonical token.
 *
 * <p>A <code>UUID</code> is the canonical hyphenated form of a UUID in either letter case, a
 * <code>STRING</code> is any non-empty string, an <code>INTEGER</code> is an optionally signed
 * sequence of digits that fits in an integer, a <code>DECIMAL</code> is an optionally signed sequence of
 * digits with an optional fraction and without an exponent, and a <code>DATETIME</code> is an ISO-8601 date
 * or date-time that exists in the calendar, whose instant in UTC falls between years 0001 and 9999.</p>
 *
 * <p>A <code>BOOLEAN</code> is the text <code>true</code> or <code>false</code>, as a filter carries it. A cursor
 * carries the value of the row instead, so there it is a boolean, 0, or 1.</p>
 *
 * <p>No kind accepts a trailing line break. A date-time separates the date from the time with a
 * <code>T</code> or a single space (the RFC 3339 form, so the SQL stored form
 * <code>2026-09-14 09:00:00.000000</code> matches), and carries an hour from 00 to 23, a minute and
 * a second from 00 to 59, an optional fraction of up to nine digits, and an optional <code>Z</code>
 * or <code>±HH:MM</code> offset of at most 14 hours in either direction.</p>
 */
enum ValueKind: string
{
    case UUID = 'uuid';
    case STRING = 'string';
    case BOOLEAN = 'boolean';
    case DECIMAL = 'decimal';
    case INTEGER = 'integer';
    case DATETIME = 'datetime';

    /**
     * Tells whether the value matches this kind.
     *
     * @param string $value The value to test against the kind.
     * @return bool True when the value matches the kind.
     */
    public function matches(string $value): bool
    {
        return match ($this) {
            ValueKind::UUID     => preg_match('/^[\da-f]{8}(-[\da-f]{4}){3}-[\da-f]{12}$/Di', $value) === 1,
            ValueKind::STRING   => $value !== '',
            ValueKind::BOOLEAN  => $value === 'true' || $value === 'false',
            ValueKind::DECIMAL  => preg_match('/^-?\d++(?:\.\d++)?$/D', $value) === 1,
            ValueKind::INTEGER  => DecimalInteger::isValid(value: $value),
            ValueKind::DATETIME => !is_null(DateTimeText::tryFrom(value: $value))
        };
    }

    /**
     * Tells whether this kind holds a truth value.
     *
     * @return bool True for the BOOLEAN kind.
     */
    public function isBoolean(): bool
    {
        return $this === ValueKind::BOOLEAN;
    }

    /**
     * Tells whether this kind holds a number that may have a fraction.
     *
     * @return bool True for the DECIMAL kind.
     */
    public function isDecimal(): bool
    {
        return $this === ValueKind::DECIMAL;
    }
}
