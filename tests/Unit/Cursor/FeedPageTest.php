<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Cursor;

use Closure;
use Generator;
use LogicException;
use PHPUnit\Framework\TestCase;
use TinyBlocks\HttpQuery\Cursor\ChangeFeed;
use TinyBlocks\HttpQuery\Cursor\FeedPage;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Instant;

final class FeedPageTest extends TestCase
{
    private Closure $keysOf;

    private Instant $readAt;

    private ChangeFeed $changeFeed;

    protected function setUp(): void
    {
        $this->keysOf = static fn(array $row): array => [$row['changed_at'], $row['id']];
        $this->readAt = Instant::fromString(value: '2026-01-15 10:32:00.250000');
        $this->changeFeed = ChangeFeed::from(overlap: Duration::fromMinutes(minutes: 2), lowestId: 0);
    }

    public function testFromWhenLimitIsZeroThenPageSizeOutOfRange(): void
    {
        /** @Given the cursor of the next poll */
        $cursor = Token::fromKeys(keys: ['2026-01-15 10:31:00.000000', 7]);

        /** @Then an exception indicating the page size is out of range should be thrown */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <0> must be greater than or equal to 1.');

        /** @When creating a page of zero, which would always be full */
        FeedPage::from(items: [], limit: Limit::of(size: 0), cursor: $cursor);
    }

    public function testMapWhenPageIsFullThenKeepsTheCursorAndTheHint(): void
    {
        /** @Given a full page of the feed */
        $page = $this->changeFeed->pageAfter(
            items: [['id' => 7, 'changed_at' => '2026-01-15 10:31:00.000000']],
            limit: Limit::of(size: 1),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @When mapping its rows to the ones of the response */
        $view = $page->map(transformation: static fn(array $row): array => ['id' => $row['id']]);

        /** @Then the page carries the mapped rows */
        self::assertSame([['id' => 7]], $view->items()->toArray());

        /** @And the cursor of the original ones, still telling to poll again */
        self::assertSame($page->metadata(), $view->metadata());
    }

    public function testPageAfterWhenLimitIsZeroThenPageSizeOutOfRange(): void
    {
        /** @Then an exception indicating the page size is out of range should be thrown */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <0> must be greater than or equal to 1.');

        /** @When reading a page of zero */
        $this->changeFeed->pageAfter(
            items: [],
            limit: Limit::of(size: 0),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );
    }

    public function testPageAfterWhenLimitIsNegativeThenPageSizeOutOfRange(): void
    {
        /** @Given a stream that fails when read past its first row */
        $rows = (static function (): Generator {
            yield ['id' => 1, 'changed_at' => '2026-01-15 10:31:00.000000'];

            throw new LogicException(message: 'The rows were read.');
        })();

        /** @Then an exception indicating the page size is out of range should be thrown */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <-1> must be greater than or equal to 1.');

        /** @When reading a page of a negative size */
        $this->changeFeed->pageAfter(
            items: $rows,
            limit: Limit::of(size: -1),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );
    }

    public function testPageAfterWhenPageIsEmptyThenTheCursorIsTheOverlapStart(): void
    {
        /** @Given a feed without rows */
        $rows = [];

        /** @When reading a page of it */
        $page = $this->changeFeed->pageAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then the page has no rows and nothing to poll at once */
        self::assertSame([], $page->items()->elements());
        self::assertFalse($page->hasNext());

        /** @And its cursor is the start of the overlap */
        self::assertSame(['2026-01-15 10:30:00.250000', 0], $page->cursor()->toArray());
    }

    public function testPageAfterWhenPageIsFullThenTheConsumerPollsAgainAtOnce(): void
    {
        /** @Given two rows changed inside the overlap */
        $rows = [
            ['id' => 1, 'changed_at' => '2026-01-15 10:31:00.000000'],
            ['id' => 2, 'changed_at' => '2026-01-15 10:31:30.500000']
        ];

        /** @When reading a page of two */
        $page = $this->changeFeed->pageAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it tells to poll again, after the last row */
        self::assertSame([
            'cursor'   => Token::fromKeys(keys: ['2026-01-15 10:31:30.500000', 2])->toString(),
            'has_next' => true
        ], $page->metadata());
    }

    public function testToResponseWhenRowsAreGivenThenRendersTheDataAndTheMeta(): void
    {
        /** @Given the cursor of the next poll */
        $cursor = Token::fromKeys(keys: ['2026-01-15 10:31:00.000000', 7]);

        /** @And a page built from rows that have keys and a moment */
        $page = FeedPage::from(
            items: ['first' => ['id' => 7, 'changed_at' => Instant::fromString(value: '2026-01-15 10:31:00')]],
            limit: Limit::of(size: 2),
            cursor: $cursor
        );

        /** @When rendering it as a response */
        $response = $page->toResponse();

        /** @Then the body carries the rows as a list, and the cursor with the hint in the meta */
        self::assertSame([
            'data' => [['id' => 7, 'changed_at' => '2026-01-15T10:31:00+00:00']],
            'meta' => ['cursor' => $cursor->toString(), 'has_next' => false]
        ], json_decode($response->getBody()->getContents(), true));

        /** @And there is no link, because a feed has no end */
        self::assertFalse($response->hasHeader('Link'));
    }

    public function testPageAfterWhenRowsAreStreamedInBatchesThenStopsAtThePageSize(): void
    {
        /** @Given a stream of two batches that repeat their keys and fails when read past the second row */
        $rows = (static function (): Generator {
            yield from [['id' => 1, 'changed_at' => '2026-01-15 10:31:00.000000']];
            yield from [['id' => 2, 'changed_at' => '2026-01-15 10:31:10.000000']];

            throw new LogicException(message: 'The row beyond the page was read.');
        })();

        /** @When reading a page of two */
        $page = $this->changeFeed->pageAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it carries the row of each batch */
        self::assertSame([
            ['id' => 1, 'changed_at' => '2026-01-15 10:31:00.000000'],
            ['id' => 2, 'changed_at' => '2026-01-15 10:31:10.000000']
        ], $page->items()->elements());
    }

    public function testPageAfterWhenPageIsPartialThenTheConsumerWaitsForTheNextPoll(): void
    {
        /** @Given a row changed before the overlap */
        $rows = [['id' => 1, 'changed_at' => '2026-01-15 10:00:00.000000']];

        /** @When reading a page of two */
        $page = $this->changeFeed->pageAfter(
            items: $rows,
            limit: Limit::of(size: 2),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then it tells that there is nothing to poll at once, and continues after the row */
        self::assertSame([
            'cursor'   => Token::fromKeys(keys: ['2026-01-15 10:00:00.000000', 1])->toString(),
            'has_next' => false
        ], $page->metadata());
    }

    public function testToResponseWhenTheIdentifierIsBinaryThenThrowsCursorIsNotEncodable(): void
    {
        /** @Given a full page whose identifier is not text */
        $page = $this->changeFeed->pageAfter(
            items: [['id' => "\xff\xfe", 'changed_at' => '2026-01-15 10:31:00.000000']],
            limit: Limit::of(size: 1),
            keysOf: $this->keysOf,
            readAt: $this->readAt
        );

        /** @Then an exception indicating the cursor cannot be written should be thrown */
        $this->expectException(CursorIsNotEncodable::class);

        /** @When rendering it as a response */
        $page->toResponse();
    }
}
