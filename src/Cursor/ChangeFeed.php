<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Cursor;

use Closure;
use TinyBlocks\Collection\Collection;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Internal\Cursor\OverlapStart;
use TinyBlocks\HttpQuery\Internal\Cursor\PageEnd;
use TinyBlocks\HttpQuery\Internal\Limit as PageSize;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Exceptions\InvalidInstant;
use TinyBlocks\Time\Instant;

/**
 * Change feed read by polling, whose rows are ordered by the moment they changed and then by identifier.
 *
 * <p>A row is stamped before its transaction commits, so it can become visible after a later row was already
 * read. The feed therefore never leaves a consumer at the head. Once a page is not full, the next poll starts
 * again at the overlap start, the moment of the read minus the overlap, so a row that committed late is still
 * found.</p>
 *
 * <p>The consequence is that a consumer receives the same row more than once and must discard the repeated
 * ones. A full page moves the cursor past the rows still to commit, and only the partial page that ends the
 * read goes back for them. The overlap must therefore outlast the longest transaction that writes to the feed
 * plus the time the consumer takes to read the full pages, since a row outside it is still missed.</p>
 */
final readonly class ChangeFeed
{
    private function __construct(private Duration $overlap, private int|string $lowestId)
    {
    }

    /**
     * Creates a ChangeFeed from the overlap and the lowest identifier.
     *
     * @param Duration $overlap How far before the moment of the read the next poll starts again.
     * @param int|string $lowestId An identifier ordered before every identifier of the feed, so that no row
     * changed exactly at the overlap start is skipped.
     * @return ChangeFeed The change feed.
     */
    public static function from(Duration $overlap, int|string $lowestId): ChangeFeed
    {
        return new ChangeFeed(overlap: $overlap, lowestId: $lowestId);
    }

    /**
     * Returns the page of the rows read, with the cursor of the next poll and whether to poll again at once.
     *
     * <p>The cursor is the one of {@see ChangeFeed::cursorAfter()}.</p>
     *
     * @template TElement
     * @param iterable<TElement> $items The rows read, ordered by the moment of the change and the identifier.
     * Rows beyond the page size are not read.
     * @param Limit $limit The page size.
     * @param Closure(TElement): array{string, int|string} $keysOf Extracts the moment of the change and the
     * identifier from a row, as in <code>cursorAfter</code>.
     * @param Instant $readAt The moment of the read, taken before the rows are read.
     * @return FeedPage<TElement> The page carrying the rows and the cursor.
     * @throws InvalidInstant If the page is not full and the overlap start is outside the range of an Instant, or if
     * the page is partial and the moment of its last row is not in a supported form.
     * @throws PageSizeOutOfRange If the page size is less than 1.
     */
    public function pageAfter(iterable $items, Limit $limit, Closure $keysOf, Instant $readAt): FeedPage
    {
        $size = PageSize::from(value: $limit->toInteger());
        $upToTheLimit = Collection::createLazyFrom(elements: $items)->slice(offset: 0, length: $size->value());

        /** @var list<TElement> $rows */
        $rows = iterator_to_array($upToTheLimit, false);

        return FeedPage::from(
            items: $rows,
            limit: $limit,
            cursor: $this->cursorAfter(items: $rows, limit: $limit, keysOf: $keysOf, readAt: $readAt)
        );
    }

    /**
     * Returns the cursor the next poll starts after, which is never absent.
     *
     * <ul>
     * <li>A full page continues after its last row.</li>
     * <li>A partial page continues after its last row when that row changed before the overlap start, and at
     * the overlap start otherwise.</li>
     * <li>An empty page continues at the overlap start.</li>
     * </ul>
     *
     * <p>The keys are the moment of the change and the identifier, in this order. Those of a row are kept as
     * the extractor returns them, and the overlap start is written as <code>Y-m-d H:i:s.u</code> in UTC. So the
     * database must store the moment in UTC, and the session that reads the feed must be in UTC, because
     * PostgreSQL <code>timestamptz</code> and MySQL <code>TIMESTAMP</code> are read in the timezone of the
     * session.</p>
     *
     * @template TElement
     * @param iterable<TElement> $items The rows read, ordered by the moment of the change and the identifier.
     * Rows beyond the page size are not read.
     * @param Limit $limit The page size.
     * @param Closure(TElement): array{string, int|string} $keysOf Extracts the moment of the change and the
     * identifier from a row. The moment is an ISO 8601 date-time with an offset, or a
     * <code>Y-m-d H:i:s</code> date-time in UTC with an optional fraction of up to six digits.
     * @param Instant $readAt The moment of the read, taken before the rows are read.
     * @return Token The cursor the next poll starts after.
     * @throws InvalidInstant If the page is not full and the overlap start is outside the range of an Instant, or if
     * the page is partial and the moment of its last row is not in a supported form.
     * @throws PageSizeOutOfRange If the page size is less than 1.
     */
    public function cursorAfter(iterable $items, Limit $limit, Closure $keysOf, Instant $readAt): Token
    {
        $page = PageEnd::from(items: $items, limit: PageSize::from(value: $limit->toInteger()));

        if ($page->isFull()) {
            return $page->toPosition(keysOf: $keysOf)->toToken();
        }

        $overlapStart = OverlapStart::from(moment: $readAt->minus(duration: $this->overlap), lowestId: $this->lowestId);

        if ($page->isEmpty()) {
            return $overlapStart->toPosition()->toToken();
        }

        return $overlapStart->orEarlier(position: $page->toPosition(keysOf: $keysOf))->toToken();
    }
}
