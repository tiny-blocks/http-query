<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Cursor;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use stdClass;
use Test\TinyBlocks\HttpQuery\Models\OrderStore;
use Test\TinyBlocks\HttpQuery\Models\PaymentStore;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Pagination;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Direction;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Internal\Cursor\SortKeys;
use TinyBlocks\HttpQuery\Order;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

final class KeysetTest extends TestCase
{
    private Schema $schema;

    protected function setUp(): void
    {
        $this->schema = Schema::create()->sortable(fields: ['id', 'name', 'created_at']);
    }

    public function testLimitThenReturnsThePageSize(): void
    {
        /** @Given a keyset view built from a request carrying a sort and a page size of fifteen */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(parameters: ['sort' => 'id', 'page' => ['size' => '15']])
        )->keyset();

        /** @When reading the page size */
        $limit = $keyset->limit();

        /** @Then it returns the requested page size */
        self::assertSame(15, $limit->toInteger());
    }

    public function testOrdersWhenSortGivenThenReturnsItsOrders(): void
    {
        /** @Given a keyset view built from a descending sort over a single field */
        $keyset = Criteria::fromQuery(schema: $this->schema, request: Query::from(parameters: ['sort' => '-name']))
            ->keyset();

        /** @When reading the orders */
        $orders = $keyset->orders();

        /** @Then it returns the orders of the effective sort */
        self::assertEquals([Order::from(field: 'name', direction: Direction::DESCENDING)], $orders);
    }

    public function testPageWhenKeysOfGivenThenUsesTheExtractor(): void
    {
        /** @Given a keyset view built from a request carrying a sort and a page size of two */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(parameters: ['sort' => 'id', 'page' => ['size' => '2']])
        )->keyset();

        /** @When building the page from the items and an explicit key extractor */
        $page = $keyset->page(items: [10, 20, 30], keysOf: static fn(int $element): array => [$element]);

        /** @Then the items are trimmed to the page size */
        self::assertSame([10, 20], $page->items()->toArray());

        /** @And the next pagination anchors on the keys extracted from the last retained element */
        self::assertEquals(
            Pagination::from(
                cursor: Token::fromKeys(keys: [20])->boundTo(sort: Sort::fromExpression(expression: 'id')),
                perPage: 2
            ),
            $page->next()
        );
    }

    public function testHasCursorWhenNoIncomingCursorThenIsFalse(): void
    {
        /** @Given a keyset view built from a request carrying no cursor */
        $keyset = Criteria::fromQuery(schema: $this->schema, request: Query::from(parameters: ['sort' => 'id']))
            ->keyset();

        /** @When asking whether it follows a cursor */
        $hasCursor = $keyset->hasCursor();

        /** @Then it does not, as on every first page */
        self::assertFalse($hasCursor);
    }

    public function testHasCursorWhenIncomingCursorGivenThenIsTrue(): void
    {
        /** @Given a keyset view built from a request carrying a cursor */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(
                parameters: ['sort' => 'id', 'page' => ['cursor' => Token::fromKeys(keys: [null])->toString()]]
            )
        )->keyset();

        /** @When asking whether it follows a cursor */
        $hasCursor = $keyset->hasCursor();

        /** @Then it does, although the only key value is null */
        self::assertTrue($hasCursor);

        /** @And the key value is the null the cursor carries */
        self::assertSame(['id' => null], $keyset->cursor());
    }

    public function testPageWhenRowsComeInTwoBatchesThenNoRowIsLost(): void
    {
        /** @Given rows read in two batches whose keys repeat */
        $rows = static function (): Generator {
            yield from [['id' => 1], ['id' => 2]];
            yield from [['id' => 3], ['id' => 4]];
        };

        /** @And a keyset view with a page size of three */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(parameters: ['sort' => 'id', 'page' => ['size' => '3']])
        )->keyset();

        /** @When building the page from them */
        $page = $keyset->page(items: $rows());

        /** @Then it carries the first rows in the given order */
        self::assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $page->items()->toArray());

        /** @And the next cursor continues after the last of them */
        self::assertSame([3], $page->next()?->cursor()->toArray());
    }

    #[DataProvider('walks')]
    public function testPageWhenKeyIsAnInstantThenEveryRowIsReadOnce(int $size, string $sort, OrderStore $orders): void
    {
        /** @Given orders whose creation is read as an Instant, at a whole second in some of them or in all */

        /** @When following the next cursor until the last page */
        $ids = $orders->walkedIds(size: $size, sort: $sort);

        /** @Then every order is seen once, in the order of the sort */
        self::assertSame($orders->orderedIds(sort: $sort), $ids);
    }

    public function testPageWhenRowsAreObjectsThenEveryColumnIsWritten(): void
    {
        /** @Given payments read from the database as objects, the last one with a column that is null */
        /** @var array{stdClass, stdClass} $payments */
        $payments = PaymentStore::sortingNullsLowest()->paymentsAsObjects();

        /** @And the payer of the last one, decoded from a JSON column */
        $payments[1]->payer = json_decode('{"name":"Ana","phone":null}');

        /** @And a keyset view built from a request carrying a sort */
        $keyset = Criteria::fromQuery(schema: $this->schema, request: Query::from(parameters: ['sort' => 'id']))
            ->keyset();

        /** @When rendering the page of those payments */
        $response = $keyset
            ->page(items: $payments, keysOf: static fn(stdClass $payment): array => [$payment->id])
            ->toResponse(baseUri: '/v1/payments');

        /** @Then every payment is written with its columns, the null one and the nested ones included */
        self::assertStringStartsWith(
            '{"data":[{"id":3,"paid_at":"2026-01-04"},{"id":4,"paid_at":null,"payer":{"name":"Ana","phone":null}}],',
            (string)$response->getBody()
        );
    }

    public function testCursorWhenNoIncomingCursorThenEverySortFieldIsNull(): void
    {
        /** @Given a keyset view built from a request carrying a sort over two fields */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(parameters: ['sort' => 'created_at,id', 'page' => ['size' => '2']])
        )->keyset();

        /** @When reading the incoming cursor key values */
        $cursor = $keyset->cursor();

        /** @Then every sort field is present with a null value */
        self::assertSame(['created_at' => null, 'id' => null], $cursor);
    }

    public function testPageWhenNoKeysOfGivenThenDerivesKeysFromTheSortFields(): void
    {
        /** @Given a keyset view built from a request carrying a sort and a page size of two */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(parameters: ['sort' => 'id', 'page' => ['size' => '2']])
        )->keyset();

        /** @When building the page from array rows without a key extractor */
        $page = $keyset->page(items: [['id' => 10], ['id' => 20], ['id' => 30]]);

        /** @Then the items are trimmed to the page size */
        self::assertSame([['id' => 10], ['id' => 20]], $page->items()->toArray());

        /** @And the next pagination anchors on the sort-field keys of the last retained row */
        self::assertEquals(
            Pagination::from(
                cursor: Token::fromKeys(keys: [20])->boundTo(sort: Sort::fromExpression(expression: 'id')),
                perPage: 2
            ),
            $page->next()
        );
    }

    public function testCursorWhenIncomingCursorGivenThenKeysValuesBySortField(): void
    {
        /** @Given an opaque token produced from the ordering key values */
        $token = Token::fromKeys(keys: ['2023-01-15T10:30:00Z', 5])->toString();

        /** @And a keyset view built from a request carrying that cursor and a sort over two fields */
        $keyset = Criteria::fromQuery(
            schema: $this->schema,
            request: Query::from(
                parameters: ['sort' => 'created_at,id', 'page' => ['cursor' => $token, 'size' => '2']]
            )
        )->keyset();

        /** @When reading the incoming cursor key values */
        $cursor = $keyset->cursor();

        /** @Then the values are keyed by the sort field names */
        self::assertSame(['created_at' => '2023-01-15T10:30:00Z', 'id' => 5], $cursor);
    }

    public function testCriteriaWhenTokenCannotBeDecodedThenThrowsCursorIsInvalid(): void
    {
        /** @Given a request carrying a token that never came out of the codec */
        $request = Query::from(
            parameters: ['sort' => 'created_at,id', 'page' => ['cursor' => 'not-a-cursor', 'size' => '2']]
        );

        /** @Then an exception indicating the cursor is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('Cursor token is invalid and could not be decoded.');

        /** @When the criteria is parsed from the request */
        Criteria::fromQuery(schema: $this->schema, request: $request);
    }

    public function testCriteriaWhenDecodedCountMismatchesThenThrowsCursorIsInvalid(): void
    {
        /** @Given an opaque token carrying a single key value */
        $token = Token::fromKeys(keys: [5])->toString();

        /** @And a request whose sort carries two fields */
        $request = Query::from(
            parameters: ['sort' => 'created_at,id', 'page' => ['cursor' => $token, 'size' => '2']]
        );

        /** @Then an exception indicating the cursor is invalid is raised */
        $this->expectException(CursorIsInvalid::class);

        /** @When the criteria is parsed from the request */
        Criteria::fromQuery(schema: $this->schema, request: $request);
    }

    public function testConstructorWhenInvokedThroughReflectionThenInstantiatesTheStaticOnlySortKeys(): void
    {
        /** @Given an uninitialized instance of the static-only sort-key extractor */
        $extractor = new ReflectionClass(SortKeys::class)->newInstanceWithoutConstructor();

        /** @When invoking its otherwise-uncallable private constructor */
        new ReflectionMethod(SortKeys::class, '__construct')->invoke($extractor);

        /** @Then the static-only sort-key extractor is instantiated */
        self::assertInstanceOf(SortKeys::class, $extractor);
    }

    public static function walks(): array
    {
        $withWholeSeconds = OrderStore::withWholeSeconds();
        $withMicroseconds = OrderStore::withMicroseconds();

        return [
            'Newest first, one by one'          => [
                'size'   => 1,
                'sort'   => '-created_at,-id',
                'orders' => $withMicroseconds
            ],
            'Newest first, pages of 4'          => [
                'size'   => 4,
                'sort'   => '-created_at,-id',
                'orders' => $withMicroseconds
            ],
            'Newest first, pages of 7'          => [
                'size'   => 7,
                'sort'   => '-created_at,-id',
                'orders' => $withMicroseconds
            ],
            'Newest first, pages of 25'         => [
                'size'   => 25,
                'sort'   => '-created_at,-id',
                'orders' => $withMicroseconds
            ],
            'Oldest first, one by one'          => [
                'size'   => 1,
                'sort'   => 'created_at,id',
                'orders' => $withMicroseconds
            ],
            'Oldest first, pages of 4'          => [
                'size'   => 4,
                'sort'   => 'created_at,id',
                'orders' => $withMicroseconds
            ],
            'Oldest first, pages of 7'          => [
                'size'   => 7,
                'sort'   => 'created_at,id',
                'orders' => $withMicroseconds
            ],
            'Oldest first, pages of 25'         => [
                'size'   => 25,
                'sort'   => 'created_at,id',
                'orders' => $withMicroseconds
            ],
            'Whole seconds, newest, one by one' => [
                'size'   => 1,
                'sort'   => '-created_at,-id',
                'orders' => $withWholeSeconds
            ],
            'Whole seconds, oldest, one by one' => [
                'size'   => 1,
                'sort'   => 'created_at,id',
                'orders' => $withWholeSeconds
            ]
        ];
    }
}
