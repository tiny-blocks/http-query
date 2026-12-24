<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Cursor;

use Closure;
use Generator;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\HttpQuery\Cursor\ChangeFeed;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Exceptions\InvalidInstant;
use TinyBlocks\Time\Instant;

final class ChangeFeedTest extends TestCase
{
    private const string LOWEST_ID = '00000000-0000-0000-0000-000000000000';

    private Closure $keysOf;

    private Instant $readAt;

    private ChangeFeed $changeFeed;

    protected function setUp(): void
    {
        $this->keysOf = static fn(array $row): array => [$row['changed_at'], $row['id']];
        $this->readAt = Instant::fromString(value: '2026-01-15 10:32:00.250000');
        $this->changeFeed = ChangeFeed::from(overlap: Duration::fromMinutes(minutes: 2), lowestId: self::LOWEST_ID);
    }

    public function testCursorAfterWhenEncodedThenTheSchemaAcceptsIt(): void
    {
        /** @Given a schema declaring the kinds of both cursor keys */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->cursorKey(field: 'changed_at', valueKind: ValueKind::DATETIME);

        /** @And the token a consumer received after an empty page */
        $token = $this->changeFeed->cursorAfter(
            items: [],
            limit: Limit::of(size: 1),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        )->toString();

        /** @When the consumer sends it back */
        $cursor = $schema->cursorFor(
            sort: Sort::fromExpression(expression: 'changed_at,id'),
            cursor: Token::from(token: $token)
        );

        /** @Then its keys are the overlap start and the lowest identifier */
        self::assertSame(
            ['changed_at' => '2026-01-15 10:30:00.250000', 'id' => self::LOWEST_ID],
            $cursor->keyedBy(fields: ['changed_at', 'id'])
        );
    }

    public function testCursorAfterWhenIdentifierIsNumericThenKeepsItsType(): void
    {
        /** @Given a feed whose identifiers are positive integers */
        $changeFeed = ChangeFeed::from(overlap: Duration::fromSeconds(seconds: 30), lowestId: 0);

        /** @When reading the cursor after an empty page */
        $cursor = $changeFeed->cursorAfter(
            items: [],
            limit: Limit::of(size: 1),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it continues at the start of the configured overlap, before every integer */
        self::assertSame(['2026-01-15 10:31:30.250000', 0], $cursor->toArray());
    }

    public function testCursorAfterWhenMomentIsMalformedThenInvalidInstant(): void
    {
        /** @Given a partial page whose row carries a moment without a time */
        $rows = [['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01', 'changed_at' => '2026-01-15']];

        /** @Then an exception indicating the moment is invalid should be thrown */
        $this->expectException(InvalidInstant::class);

        /** @When reading the cursor after the page */
        $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );
    }

    public function testCursorAfterWhenPageSizeIsZeroThenPageSizeOutOfRange(): void
    {
        /** @Then an exception indicating the page size is out of range should be thrown */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <0> must be greater than or equal to 1.');

        /** @When reading the cursor after a page of zero */
        $this->changeFeed->cursorAfter(
            items: [],
            limit: Limit::of(size: 0),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );
    }

    public function testCursorAfterWhenRowCommitsLateThenTheNextPollFindsIt(): void
    {
        /** @Given a row read by the first poll */
        $rows = [['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e02', 'changed_at' => '2026-01-15 10:31:50.000000']];

        /** @And a row stamped earlier that commits only after that poll */
        $late = ['2026-01-15 10:31:40.000000', '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01'];

        /** @When reading the cursor after the first poll */
        $cursor = $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then the late row is ordered after the cursor, so the next poll finds it */
        self::assertGreaterThan($cursor->toArray(), $late);
    }

    public function testCursorAfterWhenRowsAreStreamedThenStopsAtThePageSize(): void
    {
        /** @Given a stream of rows that fails when read past the second */
        $rows = (static function (): Generator {
            yield ['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01', 'changed_at' => '2026-01-15 10:31:00.000000'];
            yield ['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e02', 'changed_at' => '2026-01-15 10:31:10.000000'];

            throw new LogicException(message: 'The row beyond the page was read.');
        })();

        /** @When reading the cursor after a page of two */
        $cursor = $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it continues after the last row of the page, so the row beyond it is read by the next poll */
        self::assertSame(['2026-01-15 10:31:10.000000', '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e02'], $cursor->toArray());
    }

    public function testCursorAfterWhenPageIsFullThenContinuesAfterTheLastRow(): void
    {
        /** @Given two rows changed inside the overlap */
        $rows = [
            ['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01', 'changed_at' => '2026-01-15 10:31:00.000000'],
            ['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e02', 'changed_at' => '2026-01-15 10:31:30.500000']
        ];

        /** @When reading the cursor after a page of two */
        $cursor = $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it continues after the last row */
        self::assertSame(['2026-01-15 10:31:30.500000', '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e02'], $cursor->toArray());
    }

    public function testCursorAfterWhenPageIsEmptyThenContinuesAtTheOverlapStart(): void
    {
        /** @Given a feed without rows */
        $rows = [];

        /** @When reading the cursor after the empty page */
        $cursor = $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it continues at the overlap start, before every identifier */
        self::assertSame(['2026-01-15 10:30:00.250000', self::LOWEST_ID], $cursor->toArray());
    }

    #[DataProvider('settledRowsDataProvider')]
    public function testCursorAfterWhenLastRowPrecedesTheOverlapThenContinuesAfterIt(string $changedAt): void
    {
        /** @Given a row changed before the overlap start */
        $rows = [['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01', 'changed_at' => $changedAt]];

        /** @When reading the cursor after the partial page */
        $cursor = $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it continues after that row, its keys kept as they were read */
        self::assertSame([$changedAt, '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01'], $cursor->toArray());
    }

    #[DataProvider('unsettledRowsDataProvider')]
    public function testCursorAfterWhenLastRowIsInsideTheOverlapThenContinuesAtItsStart(string $changedAt): void
    {
        /** @Given a row changed at or after the overlap start */
        $rows = [['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01', 'changed_at' => $changedAt]];

        /** @When reading the cursor after the partial page */
        $cursor = $this->changeFeed->cursorAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it goes back to the overlap start, before every identifier */
        self::assertSame(['2026-01-15 10:30:00.250000', self::LOWEST_ID], $cursor->toArray());
    }

    public static function settledRowsDataProvider(): array
    {
        return [
            'Long before the overlap'            => ['changedAt' => '2025-12-31 23:59:59.999999'],
            'Without a fraction'                 => ['changedAt' => '2026-01-15 10:30:00'],
            'Another offset, later as text'      => ['changedAt' => '2026-01-15T12:00:00+02:00'],
            'One microsecond before the overlap' => ['changedAt' => '2026-01-15 10:30:00.249999']
        ];
    }

    public static function unsettledRowsDataProvider(): array
    {
        return [
            'After the moment of the read' => ['changedAt' => '2026-01-15 10:33:00.000000'],
            'Exactly at the overlap start' => ['changedAt' => '2026-01-15 10:30:00.250000'],
            'Inside it in another offset'  => ['changedAt' => '2026-01-15T08:31:00-02:00']
        ];
    }
}
