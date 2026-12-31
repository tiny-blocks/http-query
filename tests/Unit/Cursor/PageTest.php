<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Cursor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Cursor\Page;
use TinyBlocks\HttpQuery\Cursor\Pagination;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\NavigationTarget;
use TinyBlocks\HttpQuery\Sort;

final class PageTest extends TestCase
{
    private Sort $sort;

    private Filter $filter;

    protected function setUp(): void
    {
        $this->sort = Sort::fromExpression(expression: '');
        $this->filter = Group::none();
    }

    public function testMapWhenPageCarriesMetadataThenTheCopyKeepsIt(): void
    {
        /** @Given a cursor page carrying a counter the page cannot derive */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        )->withMetadata(metadata: ['unread_count' => 7]);

        /** @When the items are projected through a transformation */
        $mapped = $page->map(transformation: static fn(int $element): int => ($element * 2));

        /** @Then the copy keeps the supplied metadata after the pagination contents */
        self::assertSame(['per_page' => 2, 'has_next' => false, 'unread_count' => 7], $mapped->metadata());
    }

    public function testBoundToWhenThereIsNoNextPageThenKeepsTheItems(): void
    {
        /** @Given a cursor page with no next page */
        $page = Page::from(
            sort: $this->sort,
            items: [10],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @When binding it to a sort */
        $bound = $page->boundTo(sort: Sort::fromExpression(expression: 'id'));

        /** @Then it keeps the items */
        self::assertSame([10], $bound->items()->toArray());

        /** @And it still has no next page */
        self::assertNull($bound->next());
    }

    public function testNavigationWhenNoExtraElementThenHasNoNextPage(): void
    {
        /** @Given a keyset pagination with an absent incoming cursor and a page size of two */
        $pagination = Pagination::from(cursor: Token::none(), perPage: 2);

        /** @When building a cursor page from items fetched within the page size */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: $pagination
        );

        /** @Then the page reports no next page */
        self::assertFalse($page->hasNext());

        /** @And there is no next pagination */
        self::assertNull($page->next());

        /** @And the navigation lists no target */
        self::assertCount(0, $page->navigation()->targets()->toArray());

        /** @And the metadata reports no next page in grouped key order (counts and sizes, then the boolean flags) */
        self::assertSame(['per_page' => 2, 'has_next' => false], $page->metadata());
    }

    public function testBoundToWhenThereIsANextPageThenItsCursorIsBound(): void
    {
        /** @Given a sort by identifier */
        $sort = Sort::fromExpression(expression: 'id');

        /** @And a cursor page with a next page and response metadata */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 1)
        )->withMetadata(metadata: ['currency' => 'BRL']);

        /** @When binding it to the sort */
        $bound = $page->boundTo(sort: $sort);

        /** @Then the next cursor is the one of the last retained item bound to the sort */
        self::assertSame(
            Token::fromKeys(keys: [10])->boundTo(sort: $sort)->toString(),
            $bound->next()?->cursor()->toString()
        );

        /** @And the metadata is kept */
        self::assertSame($page->metadata(), $bound->metadata());
    }

    public function testWithMetadataWhenAppliedTwiceThenBothEntriesAreKept(): void
    {
        /** @Given a cursor page with no supplied metadata */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @When metadata is supplied twice */
        $counted = $page->withMetadata(metadata: ['unread_count' => 7])->withMetadata(metadata: ['muted_count' => 3]);

        /** @Then both entries follow the pagination contents, in the order they were supplied */
        self::assertSame([
            'per_page'     => 2,
            'has_next'     => false,
            'unread_count' => 7,
            'muted_count'  => 3
        ], $counted->metadata());
    }

    public function testToResponseWhenFirstCursorPageThenSelfLinkIsCursorStyle(): void
    {
        /** @Given a cursor page on the first page with no incoming cursor */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20, 30],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @When rendering the first cursor page as a JSON:API response over the orders base URI */
        $response = $page->toResponse(baseUri: '/v1/orders');

        /** @Then the self link is cursor-style, carrying only the page size and never an offset page number */
        $template = '/v1/orders?page%%5Bcursor%%5D=%s&page%%5Bsize%%5D=2';

        self::assertSame([
            'data'  => [10, 20],
            'meta'  => [
                'per_page' => 2,
                'has_next' => true
            ],
            'links' => [
                'self' => '/v1/orders?page%5Bsize%5D=2',
                'next' => sprintf($template, Token::fromKeys(keys: [20])->toString())
            ]
        ], json_decode($response->getBody()->getContents(), true));
    }

    public function testWithMetadataWhenAKeyCollidesThenThePaginationEntryWins(): void
    {
        /** @Given a cursor page with a page size of two */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @When metadata reusing a pagination key is supplied */
        $counted = $page->withMetadata(metadata: ['per_page' => 99]);

        /** @Then the pagination entry stands, and the supplied value never shadows it */
        self::assertSame(['per_page' => 2, 'has_next' => false], $counted->metadata());
    }

    public function testBoundToWhenAlreadyBoundToAnotherSortThenCursorIsInvalid(): void
    {
        /** @Given a cursor page whose next cursor is bound to a sort */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 1)
        )->boundTo(sort: Sort::fromExpression(expression: 'id'));

        /** @Then an exception indicating that the cursor belongs to another sort should be thrown */
        $this->expectException(CursorIsInvalid::class);

        /** @When binding it to another sort */
        $page->boundTo(sort: Sort::fromExpression(expression: '-id'));
    }

    #[DataProvider('namesOfDigits')]
    public function testWithMetadataWhenAnEntryIsNamedByDigitsThenTheNameIsKept(string $name): void
    {
        /** @Given a name made only of digits */

        /** @And a cursor page without supplied metadata */
        $page = Page::from(
            sort: $this->sort,
            items: [10],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @When an entry of that name is supplied */
        $counted = $page->withMetadata(metadata: [$name => 10]);

        /** @Then the entry keeps its name after the pagination contents */
        self::assertSame(['per_page' => 2, 'has_next' => false, $name => 10], $counted->metadata());
    }

    public function testToResponseWhenCursorPageGivenThenRendersBodyAndLinkHeader(): void
    {
        /** @Given an opaque token produced from ordering key values */
        $token = Token::fromKeys(keys: [5])->toString();

        /** @And a cursor page built over items fetched for the page size plus one */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20, 30],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::from(token: $token), perPage: 2)
        );

        /** @When rendering the cursor page as a JSON:API response over the orders base URI */
        $response = $page->toResponse(baseUri: '/v1/orders');

        /** @Then the response body carries the trimmed data, the meta, and the forward-only links */
        $linkTemplate = '/v1/orders?page%%5Bcursor%%5D=%s&page%%5Bsize%%5D=2';

        self::assertSame([
            'data'  => [10, 20],
            'meta'  => [
                'per_page' => 2,
                'has_next' => true
            ],
            'links' => [
                'self' => sprintf($linkTemplate, $token),
                'next' => sprintf($linkTemplate, Token::fromKeys(keys: [20])->toString())
            ]
        ], json_decode($response->getBody()->getContents(), true));

        /** @And the Link header folds the self and next relations */
        $relationTemplate = '</v1/orders?page%%5Bcursor%%5D=%s&page%%5Bsize%%5D=2>; rel="%s"';

        self::assertSame(implode(', ', [
            sprintf($relationTemplate, $token, 'self'),
            sprintf($relationTemplate, Token::fromKeys(keys: [20])->toString(), 'next')
        ]), $response->getHeaderLine('Link'));
    }

    public function testNavigationWhenExtraElementFetchedThenListsOnlyTheNextTarget(): void
    {
        /** @Given a keyset page fetched for the page size plus one with an absent incoming cursor */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20, 30],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @When reading the navigation targets */
        $targets = $page->navigation()->targets();

        /** @Then it lists a single navigation target */
        self::assertCount(1, $targets->toArray());

        /** @And the only target is the next target anchored on the forward cursor */
        self::assertEquals(
            NavigationTarget::to(
                target: Pagination::from(cursor: Token::fromKeys(keys: [20]), perPage: 2),
                relation: LinkRelation::NEXT
            ),
            $targets->first()
        );
    }

    public function testWithMetadataWhenRenderedThenMetaCarriesItAndTheLinkHeaderHolds(): void
    {
        /** @Given a cursor page carrying a counter the page cannot derive */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20, 30],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        )->withMetadata(metadata: ['unread_count' => 7]);

        /** @When rendering the cursor page as a JSON:API response over the notifications base URI */
        $response = $page->toResponse(baseUri: '/v1/notifications');

        /** @Then the supplied counter renders inside meta, after the pagination contents */
        $linkTemplate = '/v1/notifications?page%%5Bcursor%%5D=%s&page%%5Bsize%%5D=2';

        self::assertSame([
            'data'  => [10, 20],
            'meta'  => [
                'per_page'     => 2,
                'has_next'     => true,
                'unread_count' => 7
            ],
            'links' => [
                'self' => '/v1/notifications?page%5Bsize%5D=2',
                'next' => sprintf($linkTemplate, Token::fromKeys(keys: [20])->toString())
            ]
        ], json_decode($response->getBody()->getContents(), true));

        /** @And the RFC 8288 Link header still folds the self and next relations */
        $relationTemplate = '</v1/notifications?page%%5Bcursor%%5D=%s&page%%5Bsize%%5D=2>; rel="next"';

        self::assertSame(implode(', ', [
            '</v1/notifications?page%5Bsize%5D=2>; rel="self"',
            sprintf($relationTemplate, Token::fromKeys(keys: [20])->toString())
        ]), $response->getHeaderLine('Link'));
    }

    public function testMapWhenTransformationGivenThenProjectsItemsAndPreservesTheCursor(): void
    {
        /** @Given a cursor page built over items fetched for the page size plus one */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20, 30],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: Pagination::from(cursor: Token::none(), perPage: 2)
        );

        /** @And a projection template prefixing each item with a hash */
        $template = '#%d';

        /** @When mapping the items through a projection */
        $mapped = $page->map(transformation: static fn(int $element): string => sprintf($template, $element));

        /** @Then the items are projected through the transformation */
        self::assertSame(['#10', '#20'], $mapped->items()->toArray());

        /** @And the next page hint is preserved */
        self::assertTrue($mapped->hasNext());

        /** @And the next pagination still anchors on the source keys */
        self::assertEquals(Pagination::from(cursor: Token::fromKeys(keys: [20]), perPage: 2), $mapped->next());

        /** @And the metadata is preserved in grouped key order (counts and sizes, then the boolean flags) */
        self::assertSame(['per_page' => 2, 'has_next' => true], $mapped->metadata());
    }

    public function testToResponseWhenPageIsMappedThenRendersProjectedDataAndPreservedLinks(): void
    {
        /** @Given an opaque token produced from ordering key values */
        $token = Token::fromKeys(keys: [5])->toString();

        /** @And a cursor page built over array rows then projected to their identifiers */
        $page = Page::from(
            sort: $this->sort,
            items: [['id' => 10], ['id' => 20], ['id' => 30]],
            filter: $this->filter,
            keysOf: static fn(array $row): array => [$row['id']],
            pagination: Pagination::from(cursor: Token::from(token: $token), perPage: 2)
        )->map(transformation: static fn(array $row): int => $row['id']);

        /** @When rendering the mapped cursor page as a JSON:API response over the orders base URI */
        $response = $page->toResponse(baseUri: '/v1/orders');

        /** @Then the body carries the projected data, the meta, and the forward-only links */
        $template = '/v1/orders?page%%5Bcursor%%5D=%s&page%%5Bsize%%5D=2';

        self::assertSame([
            'data'  => [10, 20],
            'meta'  => [
                'per_page' => 2,
                'has_next' => true
            ],
            'links' => [
                'self' => sprintf($template, $token),
                'next' => sprintf($template, Token::fromKeys(keys: [20])->toString())
            ]
        ], json_decode($response->getBody()->getContents(), true));
    }

    public function testNavigationWhenExtraElementFetchedThenHasNextAndNextCursorAnchorsLastItem(): void
    {
        /** @Given a keyset pagination with an absent incoming cursor and a page size of two */
        $pagination = Pagination::from(cursor: Token::none(), perPage: 2);

        /** @When building a cursor page over items fetched for the page size plus one */
        $page = Page::from(
            sort: $this->sort,
            items: [10, 20, 30],
            filter: $this->filter,
            keysOf: static fn(int $element): array => [$element],
            pagination: $pagination
        );

        /** @Then the page reports a next page */
        self::assertTrue($page->hasNext());

        /** @And the items are trimmed to the page size */
        self::assertSame([10, 20], $page->items()->toArray());

        /** @And the next pagination anchors on the last retained element with the page size */
        self::assertEquals(Pagination::from(cursor: Token::fromKeys(keys: [20]), perPage: 2), $page->next());

        /** @And the metadata carries every entry in grouped key order (counts and sizes, then the boolean flags) */
        self::assertSame(['per_page' => 2, 'has_next' => true], $page->metadata());
    }

    public static function namesOfDigits(): array
    {
        return [
            'Year'     => ['name' => '2024'],
            'One code' => ['name' => '7']
        ];
    }
}
