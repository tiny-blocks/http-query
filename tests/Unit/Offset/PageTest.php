<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Offset;

use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Test\TinyBlocks\HttpQuery\Models\PaymentStore;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\Collection\Collection;
use TinyBlocks\Collection\KeyPreservation;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Exceptions\TotalIsNegative;
use TinyBlocks\HttpQuery\NavigationTarget;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Offset\Pagination;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\Mapper\Exceptions\UnmappableSource;

final class PageTest extends TestCase
{
    public function testNavigationWhenTotalIsZeroThenThereIsNoPage(): void
    {
        /** @Given a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @When building the page from a total of zero */
        $page = $criteria->page(items: [], total: 0);

        /** @Then there are no pages */
        self::assertSame(0, $page->totalPages());

        /** @And the page reports no next page */
        self::assertFalse($page->hasNext());

        /** @And the first pagination is null */
        self::assertNull($page->first());

        /** @And the last pagination is null */
        self::assertNull($page->last());

        /** @And the metadata carries a zero total and zero total pages */
        self::assertSame([
            'total'        => 0,
            'per_page'     => 20,
            'total_pages'  => 0,
            'current_page' => 1,
            'has_next'     => false,
            'has_previous' => false
        ], $page->metadata());
    }

    public function testNavigationWhenLastPageGivenThenHasNoNextPage(): void
    {
        /** @Given a criteria on the last page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '24', 'size' => '20']])
        );

        /** @When building the page from the total element count */
        $page = $criteria->page(items: ['a', 'b'], total: 480);

        /** @Then the page reports no next page */
        self::assertFalse($page->hasNext());

        /** @And the page has a previous page */
        self::assertTrue($page->hasPrevious());

        /** @And the next pagination is null */
        self::assertNull($page->next());

        /** @And the last pagination points at the last page */
        self::assertSame(24, $page->last()?->page());
    }

    public function testItemsWhenPageGivenThenCarriesTheProvidedItems(): void
    {
        /** @Given a criteria on the third page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @When building the page and reading its items */
        $page = $criteria->page(items: ['a', 'b'], total: 480);

        /** @Then the items carry the provided elements */
        self::assertSame(['a', 'b'], $page->items()->toArray(keyPreservation: KeyPreservation::DISCARD));
    }

    public function testFromWhenTotalIsNegativeThenThrowsTotalIsNegative(): void
    {
        /** @Given a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @Then an exception indicating the total is negative is raised */
        $this->expectException(TotalIsNegative::class);
        $this->expectExceptionMessage('Total');

        /** @When building a page from a negative total */
        $criteria->page(items: [], total: -1);
    }

    public function testNavigationWhenFirstPageGivenThenHasNoPreviousPage(): void
    {
        /** @Given a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @When building the page from the total element count */
        $page = $criteria->page(items: ['a', 'b'], total: 480);

        /** @Then the page reports no previous page */
        self::assertFalse($page->hasPrevious());

        /** @And the page has a next page */
        self::assertTrue($page->hasNext());

        /** @And the previous pagination is null */
        self::assertNull($page->previous());

        /** @And the first pagination points at the first page */
        self::assertSame(1, $page->first()?->page());

        /** @And the next pagination points at the second page */
        self::assertSame(2, $page->next()?->page());

        /** @And the last pagination points at the last page */
        self::assertSame(24, $page->last()?->page());
    }

    public function testTotalWhenPageGivenThenReturnsTheTotalElementCount(): void
    {
        /** @Given a criteria on the first page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @When building the page from the total element count */
        $page = $criteria->page(items: ['a', 'b'], total: 480);

        /** @Then the total is the count provided across every page */
        self::assertSame(480, $page->total());
    }

    public function testWithMetadataWhenAppliedTwiceThenBothEntriesAreKept(): void
    {
        /** @Given a criteria on the first page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @And a page with no supplied metadata */
        $page = $criteria->page(items: ['a', 'b'], total: 2);

        /** @When metadata is supplied twice */
        $counted = $page->withMetadata(metadata: ['unread_count' => 7])->withMetadata(metadata: ['muted_count' => 3]);

        /** @Then both entries follow the pagination contents, in the order they were supplied */
        self::assertSame([
            'total'        => 2,
            'per_page'     => 20,
            'total_pages'  => 1,
            'current_page' => 1,
            'has_next'     => false,
            'has_previous' => false,
            'unread_count' => 7,
            'muted_count'  => 3
        ], $counted->metadata());
    }

    public function testPreviousWhenTheTotalIsZeroThenThereIsNoPreviousPage(): void
    {
        /** @Given a criteria on the fifth page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '5', 'size' => '20']])
        );

        /** @When building the page from a total of zero */
        $page = $criteria->page(items: [], total: 0);

        /** @Then there is no previous page */
        self::assertNull($page->previous());

        /** @And neither the page nor its metadata reports one */
        self::assertFalse($page->hasPrevious());
        self::assertFalse($page->metadata()['has_previous']);
    }

    public function testToResponseWhenARowContainsItselfThenUnmappableSource(): void
    {
        /** @Given a comment */
        $comment = new stdClass();

        /** @And the same comment as its own parent */
        $comment->parent = $comment;

        /** @And a page of that comment */
        $page = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []))
            ->page(items: [$comment], total: 1);

        /** @Then an exception indicating that the row cannot be written should be thrown */
        $this->expectException(UnmappableSource::class);

        /** @When rendering the page */
        $page->toResponse(baseUri: '/v1/comments');
    }

    public function testToResponseWhenItemsAreTextsThenTheyAreWrittenAsGiven(): void
    {
        /** @Given a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []));

        /** @When rendering a page of texts */
        $response = $criteria->page(items: ['paid', 'pending'], total: 2)->toResponse(baseUri: '/v1/orders');

        /** @Then the data is the list of those texts */
        self::assertStringStartsWith('{"data":["paid","pending"],', (string)$response->getBody());
    }

    public function testToResponseWhenRowsAreObjectsThenEveryColumnIsWritten(): void
    {
        /** @Given payments read from the database as objects, the last one with a column that is null */
        /** @var array{stdClass, stdClass} $payments */
        $payments = PaymentStore::sortingNullsLowest()->paymentsAsObjects();

        /** @And the payer of the last one, decoded from a JSON column */
        $payments[1]->payer = json_decode('{"name":"Ana","phone":null}');

        /** @And a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []));

        /** @When rendering the page of those payments */
        $response = $criteria->page(items: $payments, total: 2)->toResponse(baseUri: '/v1/payments');

        /** @Then every payment is written with its columns, the null one and the nested ones included */
        self::assertStringStartsWith(
            '{"data":[{"id":3,"paid_at":"2026-01-04"},{"id":4,"paid_at":null,"payer":{"name":"Ana","phone":null}}],',
            (string)$response->getBody()
        );
    }

    #[DataProvider('rowsWithKeys')]
    public function testToResponseWhenRowsCarryKeysThenDataIsAListOfEveryRow(iterable $rows): void
    {
        /** @Given rows whose keys are texts or repeat */

        /** @And a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []));

        /** @When rendering the page of those rows */
        $response = $criteria->page(items: $rows, total: 3)->toResponse(baseUri: '/v1/orders');

        /** @Then the data is the list of every row in the given order */
        self::assertStringStartsWith('{"data":[{"id":1},{"id":2},{"id":3}],', (string)$response->getBody());
    }

    public function testTotalPagesWhenTotalIsNotAMultipleOfPerPageThenRoundsUp(): void
    {
        /** @Given a criteria on the first page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @When building the page from a total that is not a multiple of the page size */
        $page = $criteria->page(items: ['a', 'b'], total: 21);

        /** @Then the total number of pages rounds the division up */
        self::assertSame(2, $page->totalPages());
    }

    public function testWithMetadataWhenAKeyCollidesThenThePaginationEntryWins(): void
    {
        /** @Given a criteria on the first page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @And a page built from a total of two */
        $page = $criteria->page(items: ['a', 'b'], total: 2);

        /** @When metadata reusing a pagination key is supplied */
        $counted = $page->withMetadata(metadata: ['total' => 99]);

        /** @Then the pagination entry stands and the supplied value never shadows it */
        self::assertSame([
            'total'        => 2,
            'per_page'     => 20,
            'total_pages'  => 1,
            'current_page' => 1,
            'has_next'     => false,
            'has_previous' => false
        ], $counted->metadata());
    }

    public function testMetadataWhenMiddlePageGivenThenCarriesEveryFlagAndCount(): void
    {
        /** @Given a criteria on a middle page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @When building the page from the total element count */
        $page = $criteria->page(items: ['a', 'b'], total: 480);

        /** @Then the metadata carries every entry in grouped key order (counts and sizes, then the boolean flags) */
        self::assertSame([
            'total'        => 480,
            'per_page'     => 20,
            'total_pages'  => 24,
            'current_page' => 3,
            'has_next'     => true,
            'has_previous' => true
        ], $page->metadata());
    }

    #[DataProvider('namesOfDigits')]
    public function testWithMetadataWhenAnEntryIsNamedByDigitsThenTheNameIsKept(string $name): void
    {
        /** @Given a name made only of digits */

        /** @And a page without supplied metadata */
        $page = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []))->page(items: [], total: 0);

        /** @When an entry of that name and another one are supplied in two calls */
        $counted = $page->withMetadata(metadata: [$name => 10])->withMetadata(metadata: ['unread_count' => 7]);

        /** @Then the first entry keeps its name */
        self::assertSame(10, $counted->metadata()[$name]);

        /** @And the other one is kept */
        self::assertSame(7, $counted->metadata()['unread_count']);
    }

    public function testNavigationWhenFirstPageGivenThenOmitsThePreviousRelation(): void
    {
        /** @Given a criteria on the first page of a multi-page result */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @And a page on that first page */
        $page = $criteria->page(items: [], total: 480);

        /** @When reading the relations of the navigation targets */
        $relations = $page->navigation()->targets()
            ->map(transformations: static fn(NavigationTarget $target): string => $target->relation()->value)
            ->toArray(keyPreservation: KeyPreservation::DISCARD);

        /** @Then it lists the first, next, and last relations while omitting the previous relation */
        self::assertSame(['first', 'next', 'last'], $relations);
    }

    public function testPreviousWhenThePageIsAfterTheLastThenPointsAtTheLastPage(): void
    {
        /** @Given a criteria far beyond the last page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '999', 'size' => '20']])
        );

        /** @When building the page from a total spanning two pages */
        $page = $criteria->page(items: [], total: 40);

        /** @Then the previous page is the last one */
        self::assertSame(2, $page->previous()?->page());

        /** @And the page keeps its own number */
        self::assertSame(999, $page->currentPage());
    }

    public function testToResponseWhenMiddlePageGivenThenRendersBodyAndLinkHeader(): void
    {
        /** @Given a criteria on the third page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a page built over items keyed by their positions */
        $page = $criteria->page(items: [5 => 'a', 9 => 'b'], total: 480);

        /** @When rendering the page as a JSON:API response over the orders base URI */
        $response = $page->toResponse(baseUri: '/v1/orders');

        /** @Then the response body carries the zero-based data, the meta, and the navigation links */
        self::assertSame([
            'data'  => ['a', 'b'],
            'meta'  => [
                'total'        => 480,
                'per_page'     => 20,
                'total_pages'  => 24,
                'current_page' => 3,
                'has_next'     => true,
                'has_previous' => true
            ],
            'links' => [
                'self'  => '/v1/orders?page%5Bnumber%5D=3&page%5Bsize%5D=20',
                'first' => '/v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=20',
                'prev'  => '/v1/orders?page%5Bnumber%5D=2&page%5Bsize%5D=20',
                'next'  => '/v1/orders?page%5Bnumber%5D=4&page%5Bsize%5D=20',
                'last'  => '/v1/orders?page%5Bnumber%5D=24&page%5Bsize%5D=20'
            ]
        ], json_decode($response->getBody()->getContents(), true));

        /** @And the Link header folds every relation in navigation order */
        self::assertSame(implode(', ', [
            '</v1/orders?page%5Bnumber%5D=3&page%5Bsize%5D=20>; rel="self"',
            '</v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="first"',
            '</v1/orders?page%5Bnumber%5D=2&page%5Bsize%5D=20>; rel="prev"',
            '</v1/orders?page%5Bnumber%5D=4&page%5Bsize%5D=20>; rel="next"',
            '</v1/orders?page%5Bnumber%5D=24&page%5Bsize%5D=20>; rel="last"'
        ]), $response->getHeaderLine('Link'));
    }

    #[DataProvider('rowsWithObjects')]
    public function testToResponseWhenAnObjectIsInsideARowThenItIsWrittenByItsValue(array $row, string $expected): void
    {
        /** @Given a row that holds an object at some depth, and its written form */

        /** @And a criteria on the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []));

        /** @When rendering the page of a plain row followed by that one */
        $response = $criteria->page(items: [['id' => 1], $row], total: 2)->toResponse(baseUri: '/v1/orders');

        /** @Then the object is written by its value */
        $template = '{"data":[{"id":1},%s],';

        self::assertStringStartsWith(sprintf($template, $expected), (string)$response->getBody());
    }

    public function testNavigationWhenMiddlePageGivenThenExposesEverySurroundingPage(): void
    {
        /** @Given a criteria on a middle page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @When building the page from the total element count */
        $page = $criteria->page(items: ['a', 'b'], total: 480);

        /** @Then the current page number is preserved */
        self::assertSame(3, $page->currentPage());

        /** @And the total number of pages is derived from the total and the page size */
        self::assertSame(24, $page->totalPages());

        /** @And the offset is derived from the page and the page size */
        self::assertSame(40, $page->offset());

        /** @And the next pagination points at the fourth page */
        self::assertSame(4, $page->next()?->page());

        /** @And the previous pagination points at the second page */
        self::assertSame(2, $page->previous()?->page());

        /** @And the first pagination points at the first page */
        self::assertSame(1, $page->first()?->page());

        /** @And the last pagination points at the last page */
        self::assertSame(24, $page->last()?->page());
    }

    public function testToResponseWhenMetadataIsACollectionThenItsElementsAreWritten(): void
    {
        /** @Given a page with a collection in its metadata */
        $page = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []))
            ->page(items: [], total: 0)
            ->withMetadata(metadata: ['statuses' => Collection::createFrom(elements: ['paid', 'pending'])]);

        /** @When rendering the page */
        $response = $page->toResponse(baseUri: '/v1/orders');

        /** @Then the metadata has the elements of the collection */
        self::assertStringContainsString('"statuses":["paid","pending"]', (string)$response->getBody());
    }

    public function testWithMetadataWhenRenderedThenMetaCarriesItAndTheLinkHeaderHolds(): void
    {
        /** @Given a criteria on the first page with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @And a page carrying a counter the page cannot derive */
        $page = $criteria->page(items: ['a', 'b'], total: 2)->withMetadata(metadata: ['unread_count' => 7]);

        /** @When rendering the page as a JSON:API response over the notifications base URI */
        $response = $page->toResponse(baseUri: '/v1/notifications');

        /** @Then the supplied counter renders inside meta, after the pagination contents */
        self::assertSame([
            'data'  => ['a', 'b'],
            'meta'  => [
                'total'        => 2,
                'per_page'     => 20,
                'total_pages'  => 1,
                'current_page' => 1,
                'has_next'     => false,
                'has_previous' => false,
                'unread_count' => 7
            ],
            'links' => [
                'self'  => '/v1/notifications?page%5Bnumber%5D=1&page%5Bsize%5D=20',
                'first' => '/v1/notifications?page%5Bnumber%5D=1&page%5Bsize%5D=20',
                'last'  => '/v1/notifications?page%5Bnumber%5D=1&page%5Bsize%5D=20'
            ]
        ], json_decode($response->getBody()->getContents(), true));

        /** @And the RFC 8288 Link header still folds every present relation */
        self::assertSame(implode(', ', [
            '</v1/notifications?page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="self"',
            '</v1/notifications?page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="first"',
            '</v1/notifications?page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="last"'
        ]), $response->getHeaderLine('Link'));
    }

    public function testNavigationWhenMiddlePageGivenThenTheFirstTargetPointsAtTheFirstPage(): void
    {
        /** @Given a criteria on a middle page of a multi-page result */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a page on that middle page */
        $page = $criteria->page(items: [], total: 480);

        /** @When reading the first navigation target */
        $target = $page->navigation()->targets()->first();

        /** @Then the first target is the first page reached through the first relation */
        self::assertEquals(
            NavigationTarget::to(target: Pagination::fromPage(page: 1, perPage: 20), relation: LinkRelation::FIRST),
            $target
        );
    }

    public function testNavigationWhenTotalIsLargestIntegerThenLastPageStaysWithinTheCeiling(): void
    {
        /** @Given a criteria on the page before the ceiling with a page size of twenty */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '461168601842738790', 'size' => '20']])
        );

        /** @When building the page from the largest integer total */
        $page = $criteria->page(items: ['a'], total: PHP_INT_MAX);

        /** @Then the total number of pages is the ceiling for the page size */
        self::assertSame(461168601842738791, $page->totalPages());

        /** @And the next pagination points at the ceiling */
        self::assertSame(461168601842738791, $page->next()?->page());

        /** @And the last pagination points at the ceiling */
        self::assertSame(9223372036854775800, $page->last()?->offset());
    }

    public function testNavigationWhenMiddlePageGivenThenListsFirstPreviousNextAndLastTargets(): void
    {
        /** @Given a criteria on a middle page of a multi-page result */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a page on that middle page */
        $page = $criteria->page(items: [], total: 480);

        /** @When reading the relations of the navigation targets */
        $relations = $page->navigation()->targets()
            ->map(transformations: static fn(NavigationTarget $target): string => $target->relation()->value)
            ->toArray(keyPreservation: KeyPreservation::DISCARD);

        /** @Then it lists the first, previous, next, and last relations in semantic order */
        self::assertSame(['first', 'prev', 'next', 'last'], $relations);
    }

    public function testNavigationWhenTotalIsLargestIntegerAndPerPageIsOneThenLastPageIsLargestInteger(): void
    {
        /** @Given a criteria on the first page with a page size of one */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '1']])
        );

        /** @When building the page from the largest integer total */
        $page = $criteria->page(items: ['a'], total: PHP_INT_MAX);

        /** @Then the total number of pages is the largest integer */
        self::assertSame(PHP_INT_MAX, $page->totalPages());

        /** @And the last pagination points at the largest integer page */
        self::assertSame(PHP_INT_MAX, $page->last()?->page());
    }

    public static function rowsWithKeys(): array
    {
        return [
            'Text keys'      => [
                'rows' => ['a' => ['id' => 1], 'b' => ['id' => 2], 'c' => ['id' => 3]]
            ],
            'Two batches'    => [
                'rows' => (static function (): Generator {
                    yield from [['id' => 1], ['id' => 2]];
                    yield from [['id' => 3]];
                })()
            ],
            'Repeated texts' => [
                'rows' => (static function (): Generator {
                    yield 'order' => ['id' => 1];
                    yield 'order' => ['id' => 2];
                    yield 'order' => ['id' => 3];
                })()
            ]
        ];
    }

    public static function namesOfDigits(): array
    {
        return [
            'Year'     => ['name' => '2024'],
            'One code' => ['name' => '7']
        ];
    }

    public static function rowsWithObjects(): array
    {
        return [
            'In the row'         => [
                'row'      => ['id' => 2, 'operator' => Operator::EQUAL],
                'expected' => '{"id":2,"operator":"=="}'
            ],
            'Instant in the row' => [
                'row'      => ['id' => 2, 'created_at' => new DateTimeImmutable('2026-01-29T14:10:00+00:00')],
                'expected' => '{"id":2,"created_at":"2026-01-29T14:10:00+00:00"}'
            ],
            'In a nested array'  => [
                'row'      => ['id' => 2, 'filter' => ['names' => ['a'], 'operators' => [Operator::IN]]],
                'expected' => '{"id":2,"filter":{"names":["a"],"operators":["=in="]}}'
            ],
            'Instant in a list'  => [
                'row'      => ['id' => 2, 'dates' => [new DateTimeImmutable('2026-01-29T14:10:00+00:00')]],
                'expected' => '{"id":2,"dates":["2026-01-29T14:10:00+00:00"]}'
            ],
            'After nested plain' => [
                'row'      => ['tags' => ['a', 'b'], 'operator' => Operator::IN],
                'expected' => '{"tags":["a","b"],"operator":"=in="}'
            ]
        ];
    }
}
