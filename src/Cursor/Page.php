<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Cursor;

use Closure;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Exceptions\LinkUriIsInvalid;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Internal\ExtraMetadata;
use TinyBlocks\HttpQuery\Internal\Rendering;
use TinyBlocks\HttpQuery\Internal\Window;
use TinyBlocks\HttpQuery\Navigation;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\Mapper\Exceptions\UnmappableSource;

/**
 * Forward-only keyset (cursor) page carrying its items and the next cursor, without a total.
 *
 * @template TValue
 */
final readonly class Page
{
    /**
     * @param Collection<TValue> $items
     */
    private function __construct(
        private Sort $sort,
        private Collection $items,
        private Filter $filter,
        private ?PreservedParameters $preserved,
        private Token $nextCursor,
        private Pagination $pagination,
        private ExtraMetadata $extraMetadata
    ) {
    }

    /**
     * Creates a Page from the sort, the items, the filter, the key extractor, and the pagination.
     *
     * <p>The consumer fetches one element beyond the page size via keyset. The extra element is
     * trimmed, and its presence is read as the next-page hint. The next cursor anchors on the last
     * retained element.</p>
     *
     * @template TElement
     * @param Sort $sort The submitted sort preserved in every rendered URI.
     * @param iterable<TElement> $items The items fetched for the page size plus one.
     * @param Filter $filter The filter preserved in every rendered URI.
     * @param Closure(TElement): list<mixed> $keysOf Extracts the ordering key values from an element.
     * @param Pagination $pagination The pagination describing the current page.
     * @param PreservedParameters|null $preserved The query parameters preserved in every rendered URI, or null
     * for none.
     * @return Page<TElement> The cursor page carrying the trimmed items and the next cursor.
     */
    public static function from(
        Sort $sort,
        iterable $items,
        Filter $filter,
        Closure $keysOf,
        Pagination $pagination,
        ?PreservedParameters $preserved = null
    ): Page {
        $window = Window::from(items: $items, limit: $pagination->limit());

        /** @var TElement $last */
        $last = $window->items()->last();

        return new Page(
            sort: $sort,
            items: $window->items(),
            filter: $filter,
            preserved: $preserved,
            nextCursor: $window->hasNext() ? Token::fromKeys(keys: $keysOf($last)) : Token::none(),
            pagination: $pagination,
            extraMetadata: ExtraMetadata::none()
        );
    }

    /**
     * Returns a copy of the cursor page with the items mapped through the transformation.
     *
     * @template TNew
     * @param Closure(TValue): TNew $transformation The transformation applied to each item.
     * @return Page<TNew> A copy carrying the mapped items, preserving the cursor and the page size.
     */
    public function map(Closure $transformation): Page
    {
        /** @var Collection<TNew> $items */
        $items = $this->items->map(transformations: $transformation);

        return new Page(
            sort: $this->sort,
            items: $items,
            filter: $this->filter,
            preserved: $this->preserved,
            nextCursor: $this->nextCursor,
            pagination: $this->pagination,
            extraMetadata: $this->extraMetadata
        );
    }

    /**
     * Returns the pagination for the next page, or null when there is none.
     *
     * @return Pagination|null The pagination for the next page, or null.
     */
    public function next(): ?Pagination
    {
        return $this->nextCursor->isAbsent()
            ? null
            : Pagination::from(cursor: $this->nextCursor, perPage: $this->pagination->limit());
    }

    /**
     * Returns the items on the current page.
     *
     * @return Collection<TValue> The items on the current page.
     */
    public function items(): Collection
    {
        return $this->items;
    }

    /**
     * Returns a copy of the cursor page whose next cursor is valid only under the given sort.
     *
     * @param Sort $sort The effective sort the ordering key values belong to.
     * @return Page<TValue> A copy carrying the bound next cursor, preserving the items and the page size.
     */
    public function boundTo(Sort $sort): Page
    {
        return new Page(
            sort: $this->sort,
            items: $this->items,
            filter: $this->filter,
            preserved: $this->preserved,
            nextCursor: $this->nextCursor->boundTo(sort: $sort),
            pagination: $this->pagination,
            extraMetadata: $this->extraMetadata
        );
    }

    /**
     * Tells whether a next page exists.
     *
     * @return bool True when a next page exists.
     */
    public function hasNext(): bool
    {
        return !$this->nextCursor->isAbsent();
    }

    /**
     * Returns the cursor page as the JSON:API meta contents.
     *
     * <p>The pagination contents come first. Any metadata supplied through withMetadata follows,
     * in the order it was given, and a supplied key that repeats a pagination one is discarded.</p>
     *
     * @return array<string, mixed> The meta contents, the pagination counts and sizes first, then
     * the boolean flags, each by ascending key-name length, then the supplied metadata.
     */
    public function metadata(): array
    {
        /** @var array<string, mixed> $metadata */
        $metadata = $this->extraMetadata->after(pagination: [
            'per_page' => $this->pagination->limit(),
            'has_next' => $this->hasNext()
        ]);

        return $metadata;
    }

    /**
     * Returns the navigation exposing only the next target.
     *
     * @return Navigation The navigation listing the next page when present.
     */
    public function navigation(): Navigation
    {
        return Navigation::empty()->with(target: $this->next(), relation: LinkRelation::NEXT);
    }

    /**
     * Returns the cursor page as a response with the data, meta, and links members of JSON:API, plus the Link header.
     *
     * <p>A row that is an object is written with <strong>every property, the private ones included</strong>, and
     * its <code>jsonSerialize</code> is not called. Build the rows as arrays when an object holds a value that must
     * not leave the server.</p>
     *
     * <p>A query of the base URI is kept in every link, without the parameters the links already carry. Declare
     * <code>Schema::preserving</code> to keep the parameters of the request.</p>
     *
     * @param string $baseUri The base URI the navigation URIs are built on. Its path is enough.
     * @return ResponseInterface The response with the data, meta, and links, plus the Link header.
     * @throws CursorIsNotEncodable If a key of the next cursor cannot be written as a single JSON value.
     * @throws LinkUriIsInvalid If the base URI makes a link that is blank or has a line break or an angle bracket.
     * @throws ResponseBodyIsNotEncodable If a row or the metadata holds a value that JSON cannot carry.
     * @throws UnmappableSource If a row contains itself.
     */
    public function toResponse(string $baseUri): ResponseInterface
    {
        return Rendering::of(
            self: $this->pagination,
            sort: $this->sort,
            items: $this->items,
            filter: $this->filter,
            baseUri: $baseUri,
            metadata: $this->metadata(),
            preserved: $this->preserved,
            navigation: $this->navigation()
        );
    }

    /**
     * Returns a copy of the cursor page carrying the supplied metadata in its meta contents.
     *
     * <p>The supplied metadata is the place for a counter the consumer owns and the page cannot
     * derive, an unread total for example. It renders inside meta, so the response keeps the
     * single JSON:API envelope and the RFC 8288 Link header.</p>
     *
     * @param array<string, mixed> $metadata The metadata added to the meta contents.
     * @return Page<TValue> A copy carrying the supplied metadata, preserving the items and the cursor.
     */
    public function withMetadata(array $metadata): Page
    {
        return new Page(
            sort: $this->sort,
            items: $this->items,
            filter: $this->filter,
            preserved: $this->preserved,
            nextCursor: $this->nextCursor,
            pagination: $this->pagination,
            extraMetadata: $this->extraMetadata->with(entries: $metadata)
        );
    }
}
