<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Cursor;

use Closure;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Server\Response;
use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Internal\Limit as PageSize;
use TinyBlocks\HttpQuery\Internal\RenderedRows;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\Mapper\Exceptions\UnmappableSource;

/**
 * Page of a change feed carrying its items and the cursor of the next poll, which is never absent.
 *
 * <p>A feed has no end, so the page has no links. It tells the consumer whether to poll again at once instead.</p>
 *
 * @template TValue
 */
final readonly class FeedPage
{
    /**
     * @param Collection<TValue> $items
     */
    private function __construct(private Collection $items, private PageSize $limit, private Token $cursor)
    {
    }

    /**
     * Creates a FeedPage from the items, the page size, and the cursor of the next poll.
     *
     * @template TElement
     * @param iterable<TElement> $items The rows of the page.
     * @param Limit $limit The page size the rows were read with.
     * @param Token $cursor The cursor the next poll starts after.
     * @return FeedPage<TElement> The page of the feed.
     * @throws PageSizeOutOfRange If the page size is less than 1.
     */
    public static function from(iterable $items, Limit $limit, Token $cursor): FeedPage
    {
        /** @var Collection<TElement> $rows */
        $rows = Collection::createFrom(elements: iterator_to_array($items, false));

        return new FeedPage(items: $rows, limit: PageSize::from(value: $limit->toInteger()), cursor: $cursor);
    }

    /**
     * Returns a copy of the feed page with the items mapped through the transformation.
     *
     * @template TNew
     * @param Closure(TValue): TNew $transformation The transformation applied to each item.
     * @return FeedPage<TNew> A copy carrying the mapped items, preserving the cursor and the page size.
     */
    public function map(Closure $transformation): FeedPage
    {
        /** @var Collection<TNew> $items */
        $items = $this->items->map(transformations: $transformation);

        return new FeedPage(items: $items, limit: $this->limit, cursor: $this->cursor);
    }

    /**
     * Returns the items on the page.
     *
     * @return Collection<TValue> The items on the page.
     */
    public function items(): Collection
    {
        return $this->items;
    }

    /**
     * Returns the cursor the next poll starts after.
     *
     * @return Token The cursor, present on an empty page too.
     */
    public function cursor(): Token
    {
        return $this->cursor;
    }

    /**
     * Tells whether the page is full, so the consumer must poll again at once.
     *
     * <p>The rows can end exactly at the page size. The next poll is then empty, which costs one request and loses
     * nothing.</p>
     *
     * @return bool True when the page has as many items as the page size.
     */
    public function hasNext(): bool
    {
        return $this->limit->isReachedBy(count: $this->items->count());
    }

    /**
     * Returns the feed page as the contents of the meta member.
     *
     * @return array{cursor: string, has_next: bool} The text of the cursor and whether the page is full.
     * @throws CursorIsNotEncodable If the identifier in the cursor cannot be written as JSON.
     */
    public function metadata(): array
    {
        return ['cursor' => $this->cursor->toString(), 'has_next' => $this->hasNext()];
    }

    /**
     * Returns the feed page as a response with the data and meta members of JSON:API.
     *
     * <p>A row that is an object is written with <strong>every property, the private ones included</strong>, and
     * its <code>jsonSerialize</code> is not called. Build the rows as arrays when an object holds a value that must
     * not leave the server.</p>
     *
     * @return ResponseInterface The response with the data and the meta.
     * @throws CursorIsNotEncodable If the identifier in the cursor cannot be written as JSON.
     * @throws ResponseBodyIsNotEncodable If a row holds a value that JSON cannot carry.
     * @throws UnmappableSource If a row contains itself.
     */
    public function toResponse(): ResponseInterface
    {
        return Response::ok([
            'data' => RenderedRows::from(items: $this->items)->toArray(),
            'meta' => $this->metadata()
        ]);
    }
}
