<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Clause;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Exceptions\FilterColumnNotMapped;

final class FilterColumnsTest extends TestCase
{
    public function testWithThenMapsTheGivenColumn(): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @When extending it with an explicit column */
        $extended = $columns->with(field: 'status', column: FilterColumn::plain(column: 'pay.status'));

        /** @Then the field resolves to that column */
        self::assertSame('pay.status', $extended->for(field: 'status')->column());
    }

    public function testPlainThenMapsToThePlainColumn(): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @When mapping a plain field */
        $mapped = $columns->plain(field: 'status', column: 'pay.status');

        /** @Then the field resolves to the column with a passthrough binding */
        self::assertSame('pay.status', $mapped->for(field: 'status')->column());
        self::assertSame('%s', $mapped->for(field: 'status')->binding());
    }

    public function testForWhenFieldIsAbsentThenThrows(): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @Then an exception indicating the field has no column mapping should be thrown */
        $this->expectException(FilterColumnNotMapped::class);
        $this->expectExceptionMessage('Filter field <status> has no column mapping.');

        /** @When the absent field is resolved */
        $columns->for(field: 'status');
    }

    public function testHasWhenFieldIsMappedThenReturnsTrue(): void
    {
        /** @Given a mapping carrying a field */
        $columns = FilterColumns::create()->plain(field: 'status', column: 'pay.status');

        /** @When asking whether the field is mapped */
        $isMapped = $columns->has(field: 'status');

        /** @Then the field is reported present */
        self::assertTrue($isMapped);
    }

    public function testHasWhenFieldIsAbsentThenReturnsFalse(): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @When asking whether the field is mapped */
        $isMapped = $columns->has(field: 'status');

        /** @Then the field is reported absent */
        self::assertFalse($isMapped);
    }

    public function testWrappedThenMapsWrappingThePlaceholder(): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @When mapping a field wrapped by a binding */
        $mapped = $columns->wrapped(field: 'id', column: 'pay.id', binding: 'UUID_TO_BIN(%s)');

        /** @Then the field resolves to the column with the wrapping binding */
        self::assertSame('pay.id', $mapped->for(field: 'id')->column());
        self::assertSame('UUID_TO_BIN(%s)', $mapped->for(field: 'id')->binding());
    }

    public function testBooleanThenNormalizesTheValueToAnInteger(): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @When mapping a boolean field */
        $mapped = $columns->boolean(field: 'is_active', column: 'pme.is_active');

        /** @Then the field resolves to the column and normalizes true to one */
        self::assertSame('pme.is_active', $mapped->for(field: 'is_active')->column());
        self::assertSame(1, $mapped->for(field: 'is_active')->normalize(value: 'true'));
    }

    #[DataProvider('dateTimes')]
    public function testDateTimeThenNormalizesTheValueToUtcWithoutAnOffset(string $value, string $expected): void
    {
        /** @Given an empty mapping */
        $columns = FilterColumns::create();

        /** @When mapping a date-time field */
        $mapped = $columns->dateTime(field: 'paid_at', column: 'ord.paid_at');

        /** @Then the field resolves to the column and writes the instant in UTC */
        self::assertSame('ord.paid_at', $mapped->for(field: 'paid_at')->column());
        self::assertSame('%s', $mapped->for(field: 'paid_at')->binding());
        self::assertSame($expected, $mapped->for(field: 'paid_at')->normalize(value: $value));
    }

    public function testWithWhenFieldIsNamedByDigitsThenKeepsItAfterAnotherOne(): void
    {
        /** @Given a mapping whose field is named by digits */
        $columns = FilterColumns::create()->plain(field: '2024', column: 'rep.current');

        /** @When another field is added */
        $extended = $columns->plain(field: '2025', column: 'rep.next');

        /** @Then the first field keeps its column */
        self::assertSame('rep.current', $extended->for(field: '2024')->column());

        /** @And the new one has its own */
        self::assertSame('rep.next', $extended->for(field: '2025')->column());
    }

    public static function dateTimes(): array
    {
        return [
            'In UTC'                      => ['value' => '2026-01-15T10:30:00Z', 'expected' => '2026-01-15 10:30:00'],
            'Date alone'                  => ['value' => '2026-01-15', 'expected' => '2026-01-15 00:00:00'],
            'Behind UTC'                  => [
                'value'    => '2026-01-15T22:30:00-03:00',
                'expected' => '2026-01-16 01:30:00'
            ],
            'Ahead of UTC'                => [
                'value'    => '2026-01-15 02:00:00+05:30',
                'expected' => '2026-01-14 20:30:00'
            ],
            'Without an offset'           => ['value' => '2026-01-15T10:30:00', 'expected' => '2026-01-15 10:30:00'],
            'Fraction as it came'         => [
                'value'    => '2026-01-15T10:30:00.123456789+01:00',
                'expected' => '2026-01-15 09:30:00.123456789'
            ],
            'Not a date-time'             => ['value' => 'yesterday', 'expected' => 'yesterday'],
            'Start of a date with a mark' => ['value' => '2026-01%', 'expected' => '2026-01%']
        ];
    }
}
