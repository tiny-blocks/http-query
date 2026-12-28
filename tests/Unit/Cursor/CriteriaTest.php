<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Cursor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Page;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\SortIsRequired;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

final class CriteriaTest extends TestCase
{
    public function testFromQueryWhenEmptyThenSortIsEmpty(): void
    {
        /** @Given empty query parameters */
        $query = Query::from(parameters: []);

        /** @When building the criteria from the query */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: $query);

        /** @Then the effective sort is empty */
        self::assertTrue($criteria->sort()->isEmpty());
    }

    public function testFromQueryWhenEmptyThenComparisonsAreEmpty(): void
    {
        /** @Given empty query parameters */
        $query = Query::from(parameters: []);

        /** @When building the criteria from the query */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: $query);

        /** @Then there is no comparison */
        self::assertSame([], $criteria->comparisons());
    }

    public function testKeysetWhenBuiltWithoutCursorThenBuildsCursorPage(): void
    {
        /** @Given a schema declaring a default sort over the identifier */
        $schema = Schema::create()->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @And a criteria parsed from a request carrying a page size of two and no cursor */
        $criteria = Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['size' => '2']]));

        /** @When building a cursor page through the keyset view over the array rows fetched */
        $page = $criteria->keyset()->page(items: [['id' => 10], ['id' => 20], ['id' => 30]]);

        /** @Then the result is a cursor page */
        self::assertInstanceOf(Page::class, $page);

        /** @And the items are trimmed to the page size */
        self::assertSame([['id' => 10], ['id' => 20]], $page->items()->toArray());
    }

    public function testKeysetWhenIncomingCursorPresentThenBuildsCursorPage(): void
    {
        /** @Given an opaque token produced from ordering key values */
        $token = Token::fromKeys(keys: [5])->toString();

        /** @And a schema declaring a default sort over the identifier */
        $schema = Schema::create()->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @And a criteria parsed from a request carrying that cursor and a page size of two */
        $criteria = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token, 'size' => '2']])
        );

        /** @When building a cursor page through the keyset view over the items fetched */
        $page = $criteria->keyset()->page(items: [10, 20, 30], keysOf: static fn(int $element): array => [$element]);

        /** @Then the cursor page reports a next page */
        self::assertTrue($page->hasNext());

        /** @And the items are trimmed to the page size */
        self::assertSame([10, 20], $page->items()->toArray());
    }

    public function testKeysetWhenEffectiveSortIsEmptyThenThrowsSortIsRequired(): void
    {
        /** @Given a criteria parsed from a request carrying no sort and no schema default */
        $criteria = Criteria::fromQueryWithDefaultSchema(request: Query::from(parameters: []));

        /** @Then an exception indicating a deterministic order is required is raised */
        $this->expectException(SortIsRequired::class);
        $this->expectExceptionMessage('A keyset requires a deterministic order, but the effective sort is empty.');

        /** @When building the keyset view */
        $criteria->keyset();
    }

    public function testKeysetWhenOnlyTieBreakerDeclaredThenOrdersByItAscending(): void
    {
        /** @Given a schema completed by the identifier and declaring no default sort */
        $schema = Schema::create()->tieBreaker(field: 'id');

        /** @When building the keyset view from a request carrying no sort */
        $keyset = Criteria::fromQuery(schema: $schema, request: Query::from(parameters: []))->keyset();

        /** @Then the keyset is ordered by the identifier alone, ascending */
        self::assertEquals(Sort::fromExpression(expression: 'id')->orders(), $keyset->orders());
    }

    public function testFromQueryWhenCursorTextIsEmptyThenTheStringKindLetsItPass(): void
    {
        /** @Given an opaque token of a row whose name is empty */
        $token = Token::fromKeys(keys: [''])->toString();

        /** @And a schema declaring the name cursor key as a string */
        $schema = Schema::create()
            ->cursorKey(field: 'name', valueKind: ValueKind::STRING)
            ->defaultSort(sort: Sort::fromExpression(expression: 'name'));

        /** @When building the keyset view from a request carrying that cursor */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset();

        /** @Then the keyset carries the empty name */
        self::assertSame(['name' => ''], $keyset->cursor());
    }

    public function testFromQueryWhenNameCursorBreaksKindThenMessageOmitsTheToken(): void
    {
        /** @Given an opaque token carrying a client name and an identifier that is not a UUID */
        $token = Token::fromKeys(keys: ['Maria Silva', 'not-a-uuid'])->toString();

        /** @And a schema declaring the identifier cursor key as a UUID and a default sort by name */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: 'name,id'));

        /** @Then an exception carrying neither the token nor the client name is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessageMatches('/^Cursor token does not match the uuid kind for cursor key <id>\.$/');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    #[DataProvider('storedOffsets')]
    public function testFromQueryWhenDatetimeCursorCarriesAStoredOffsetThenKeepsIt(string $createdAt): void
    {
        /** @Given a date-time with its offset as a database writes it */

        /** @And an opaque token carrying it */
        $token = Token::fromKeys(keys: [$createdAt])->toString();

        /** @And a schema declaring the timestamp cursor key as a date-time */
        $schema = Schema::create()
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
            ->defaultSort(sort: Sort::fromExpression(expression: 'created_at'));

        /** @When building the keyset view from a request carrying that cursor */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset();

        /** @Then the keyset carries the date-time as it was read */
        self::assertSame(['created_at' => $createdAt], $keyset->cursor());
    }

    public function testFromQueryWhenCursorValueFitsDeclaredKindThenKeysetCarriesIt(): void
    {
        /** @Given an opaque token carrying a store timestamp and a UUID identifier */
        $token = Token::fromKeys(keys: ['2026-01-15 10:30:00.0', '01900000-0000-7099-8000-000000000001'])->toString();

        /** @And a schema declaring only the identifier cursor key as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @When building the keyset view from a request carrying that cursor */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset();

        /** @Then the keyset carries both values, the undeclared timestamp left unchecked */
        self::assertSame(
            ['created_at' => '2026-01-15 10:30:00.0', 'id' => '01900000-0000-7099-8000-000000000001'],
            $keyset->cursor()
        );
    }

    public function testFromQueryWhenCursorValueIsNullThenTheDeclaredKindLetsItPass(): void
    {
        /** @Given an opaque token carrying a timestamp and a null identifier */
        $token = Token::fromKeys(keys: ['2026-01-15T10:30:00Z', null])->toString();

        /** @And a schema declaring the identifier cursor key as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @When building the keyset view from a request carrying that cursor */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset();

        /** @Then the keyset carries the null value, which holds no key to check */
        self::assertSame(['created_at' => '2026-01-15T10:30:00Z', 'id' => null], $keyset->cursor());
    }

    #[DataProvider('storedValues')]
    public function testFromQueryWhenCursorValueIsTheOneOfARowThenItsKindLetsItPass(
        ValueKind $kind,
        bool|int|float|string $key
    ): void {
        /** @Given a schema declaring the kind of a cursor key */
        $schema = Schema::create()
            ->cursorKey(field: 'price', valueKind: $kind)
            ->defaultSort(sort: Sort::fromExpression(expression: 'price'));

        /** @And an opaque token carrying a value as a row holds it */
        $token = Token::fromKeys(keys: [$key])->toString();

        /** @When reading the cursor of the criteria */
        $cursor = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset()->cursor();

        /** @Then the cursor carries that value */
        self::assertSame(['price' => $key], $cursor);
    }

    public function testFromQueryWhenCustomSchemaGivenThenAppliesItsDefaultPageSize(): void
    {
        /** @Given a schema lowering the default page size and declaring a default sort */
        $schema = Schema::create()
            ->defaultPerPage(defaultPerPage: 5)
            ->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @When building the keyset view from a query carrying no page size and the schema */
        $keyset = Criteria::fromQuery(schema: $schema, request: Query::from(parameters: []))->keyset();

        /** @Then the keyset carries the schema default page size */
        self::assertSame(5, $keyset->limit()->toInteger());
    }

    public function testFromQueryWhenNoCursorThenDeclaredKindsLeaveTheFirstPageOpen(): void
    {
        /** @Given a schema declaring the identifier cursor key as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @When building the keyset view from a request carrying no cursor */
        $keyset = Criteria::fromQuery(schema: $schema, request: Query::from(parameters: []))->keyset();

        /** @Then every cursor key is null, so the first page is served */
        self::assertSame(['id' => null], $keyset->cursor());
    }

    public function testKeysetWhenNextCursorOfTieBrokenPageGivenThenCarriesEveryKey(): void
    {
        /** @Given a schema sorting by creation time, completed by a UUID identifier */
        $schema = Schema::create()
            ->sortable(fields: ['created_at'])
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->tieBreaker(field: 'id');

        /** @And the first page of one row, fetched for a client sort from the newest */
        $page = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['sort' => '-created_at', 'page' => ['size' => '1']])
        )->keyset()->page(items: [
            ['created_at' => '2026-01-15T10:30:00Z', 'id' => '01900000-0000-7099-8000-000000000002'],
            ['created_at' => '2026-01-15T10:30:00Z', 'id' => '01900000-0000-7099-8000-000000000001']
        ]);

        /** @When building the keyset view of the next page under the same submitted sort */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: [
                'sort' => '-created_at',
                'page' => ['cursor' => $page->next()?->cursor()->toString(), 'size' => '1']
            ])
        )->keyset();

        /** @Then the next page seeks past both the creation time and the identifier of the last row */
        self::assertSame(
            ['created_at' => '2026-01-15T10:30:00Z', 'id' => '01900000-0000-7099-8000-000000000002'],
            $keyset->cursor()
        );
    }

    public function testFromQueryWhenCursorPresentThenKeysetCarriesPageSizeAndCursor(): void
    {
        /** @Given an opaque token produced from a single ordering key value */
        $token = Token::fromKeys(keys: [5])->toString();

        /** @And a schema declaring a default sort over the identifier */
        $schema = Schema::create()->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @And a criteria parsed from a request carrying that cursor and a page size of ten */
        $criteria = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token, 'size' => '10']])
        );

        /** @When building the keyset view */
        $keyset = $criteria->keyset();

        /** @Then the keyset carries the requested page size */
        self::assertSame(10, $keyset->limit()->toInteger());

        /** @And the keyset decodes the incoming cursor keyed by the sort field */
        self::assertSame(['id' => 5], $keyset->cursor());
    }

    #[DataProvider('schemaCopies')]
    public function testFromQueryWhenKindDeclaredBeforeAnotherCopyThenTheCopyKeepsIt(Schema $schema): void
    {
        /** @Given a schema copy derived after the identifier cursor key was declared as a UUID */

        /** @And an opaque token whose identifier value is not a UUID */
        $token = Token::fromKeys(keys: ['not-a-uuid'])->toString();

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('does not match the uuid kind for cursor key <id>.');

        /** @When building the criteria from that copy sorted by the identifier and a request carrying the cursor */
        Criteria::fromQuery(
            schema: $schema->defaultSort(sort: Sort::fromExpression(expression: 'id')),
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        );
    }

    public function testFromQueryWhenPerPageAboveMaximumThenThrowsPageSizeOutOfRange(): void
    {
        /** @Given query parameters carrying a page size above the default maximum */
        $query = Query::from(parameters: ['page' => ['size' => '500']]);

        /** @Then an exception indicating the page size is out of range is raised */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size');

        /** @When building the criteria from the query */
        Criteria::fromQueryWithDefaultSchema(request: $query);
    }

    public function testFromQueryWhenFilterAndSortGivenThenEachSpecificationIsValidated(): void
    {
        /** @Given a schema allowing the filtered and sorted fields */
        $schema = Schema::create()
            ->sortable(fields: ['created_at'])
            ->filterable(field: 'status', operators: [Operator::EQUAL]);

        /** @And a query carrying a filter and a sort */
        $query = Query::from(parameters: ['sort' => '-created_at', 'filter' => 'status==paid']);

        /** @When building the criteria from the query and the schema */
        $criteria = Criteria::fromQuery(schema: $schema, request: $query);

        /** @Then the validated comparisons carry the filtered field and value */
        self::assertEquals(
            [Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL)],
            $criteria->comparisons()
        );

        /** @And the effective sort is the client sort */
        self::assertEquals(Sort::fromExpression(expression: '-created_at'), $criteria->sort());
    }

    public function testFromQueryWhenForgedDatetimeCursorValueThenThrowsCursorIsInvalid(): void
    {
        /** @Given an opaque token whose creation timestamp value is not a date-time */
        $token = Token::fromKeys(keys: ['garbage', '01900000-0000-7099-8000-000000000001'])->toString();

        /** @And a schema declaring the timestamp cursor key as a date-time and the identifier as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @Then an exception naming the timestamp cursor key is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('does not match the datetime kind for cursor key <created_at>.');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    public function testFromQueryWhenIntegerCursorValueFitsIntegerKindThenKeysetCarriesIt(): void
    {
        /** @Given an opaque token carrying an integer identifier */
        $token = Token::fromKeys(keys: [5])->toString();

        /** @And a schema declaring the identifier cursor key as an integer */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::INTEGER)
            ->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @When building the keyset view from a request carrying that cursor */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset();

        /** @Then the keyset carries the integer value as decoded */
        self::assertSame(['id' => 5], $keyset->cursor());
    }

    #[DataProvider('forgedValues')]
    public function testFromQueryWhenCursorValueIsNotTheOneOfARowThenThrowsCursorIsInvalid(
        ValueKind $kind,
        string $payload
    ): void {
        /** @Given a schema declaring the kind of a cursor key */
        $schema = Schema::create()
            ->cursorKey(field: 'price', valueKind: $kind)
            ->defaultSort(sort: Sort::fromExpression(expression: 'price'));

        /** @And a token that a client forged */
        $token = base64_encode($payload);

        /** @Then an exception naming the kind and the cursor key is raised */
        $template = 'Cursor token does not match the %s kind for cursor key <price>.';

        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage(sprintf($template, $kind->value));

        /** @When building the criteria from a request carrying that token */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    public function testFromQueryWhenCursorValueBreaksDeclaredKindThenThrowsCursorIsInvalid(): void
    {
        /** @Given an opaque token whose identifier value is not a UUID */
        $token = Token::fromKeys(keys: ['2026-01-15 10:30:00.000000', 'not-a-uuid'])->toString();

        /** @And a schema declaring the identifier cursor key as a UUID and a default sort over both keys */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @Then an exception naming the kind and the cursor key is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('Cursor token does not match the uuid kind for cursor key <id>.');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    public function testFromQueryWhenDatetimeCursorValueOutOfRangeThenThrowsCursorIsInvalid(): void
    {
        /** @Given an opaque token whose creation timestamp falls before year 0001 */
        $token = Token::fromKeys(keys: ['0000-12-31T23:59:59Z', '0b6f4a52-2c1d-4f7e-9a3b-5d8e1c2f4a6b'])->toString();

        /** @And a schema declaring the timestamp cursor key as a date-time and the identifier as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @Then an exception naming the kind and the timestamp cursor key is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('Cursor token does not match the datetime kind for cursor key <created_at>.');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    public function testFromQueryWhenCursorKeyIsNamedByDigitsThenItsKindIsKeptAfterAnotherOne(): void
    {
        /** @Given a schema declaring the kind of a field named by digits before another one */
        $schema = Schema::create()
            ->cursorKey(field: '7', valueKind: ValueKind::INTEGER)
            ->cursorKey(field: 'name', valueKind: ValueKind::STRING)
            ->defaultSort(sort: Sort::fromExpression(expression: '7'));

        /** @And an opaque token whose value breaks the kind of that field */
        $token = Token::fromKeys(keys: ['forged'])->toString();

        /** @Then an exception naming the kind and the cursor key is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('Cursor token does not match the integer kind for cursor key <7>.');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    public function testFromQueryWhenCursorTokenCannotBeDecodedThenTheFailureCarriesNoKeyOrKind(): void
    {
        /** @Given a schema declaring the identifier cursor key as a UUID and a default sort over it */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->defaultSort(sort: Sort::fromExpression(expression: 'id'));

        /** @And a request carrying a cursor token that cannot be decoded */
        $query = Query::from(parameters: ['page' => ['cursor' => 'not-a-token!']]);

        try {
            /** @When building the criteria from that request */
            Criteria::fromQuery(schema: $schema, request: $query);
        } catch (CursorIsInvalid $invalid) {
            /** @Then the failure carries neither a cursor key nor a kind */
            self::assertNull($invalid->field());
            self::assertNull($invalid->valueKind());
        }
    }

    #[DataProvider('cursorKeyKindMismatches')]
    public function testFromQueryWhenCursorValueBreaksItsKindThenTheMismatchCarriesTheKeyAndKind(
        array $keys,
        string $field,
        ValueKind $valueKind
    ): void {
        /** @Given cursor key values one of which breaks the kind declared for its cursor key */

        /** @And a schema declaring the timestamp cursor key as a date-time and the identifier as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @And a request carrying an opaque token wrapping those values */
        $query = Query::from(parameters: ['page' => ['cursor' => Token::fromKeys(keys: $keys)->toString()]]);

        try {
            /** @When building the criteria from that request */
            Criteria::fromQuery(schema: $schema, request: $query);
        } catch (CursorIsInvalid $invalid) {
            /** @Then the failure carries the rejected cursor key and the kind it must match */
            self::assertSame($field, $invalid->field());
            self::assertSame($valueKind, $invalid->valueKind());
        }
    }

    #[DataProvider('untypedCursorValues')]
    public function testFromQueryWhenCursorValueIsNeitherTextNorIntegerThenThrowsCursorIsInvalid(bool|float $key): void
    {
        /** @Given a cursor value that is neither text nor an integer */

        /** @And an opaque token carrying that value */
        $token = Token::fromKeys(keys: [$key])->toString();

        /** @And a schema declaring the name cursor key as a string */
        $schema = Schema::create()
            ->cursorKey(field: 'name', valueKind: ValueKind::STRING)
            ->defaultSort(sort: Sort::fromExpression(expression: 'name'));

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('does not match the string kind for cursor key <name>.');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    #[DataProvider('brokenOffsets')]
    public function testFromQueryWhenDatetimeCursorCarriesABrokenOffsetThenThrowsCursorIsInvalid(
        string $createdAt
    ): void {
        /** @Given a text close to a date-time with an offset */

        /** @And an opaque token carrying it */
        $token = Token::fromKeys(keys: [$createdAt])->toString();

        /** @And a schema declaring the timestamp cursor key as a date-time */
        $schema = Schema::create()
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
            ->defaultSort(sort: Sort::fromExpression(expression: 'created_at'));

        /** @Then an exception naming the kind and the cursor key is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('does not match the datetime kind for cursor key <created_at>.');

        /** @When building the criteria from a request carrying that cursor */
        Criteria::fromQuery(schema: $schema, request: Query::from(parameters: ['page' => ['cursor' => $token]]));
    }

    public function testFromQueryWhenStoredTimestampCursorValueFitsDatetimeKindThenKeysetCarriesIt(): void
    {
        /** @Given an opaque token whose creation timestamp is in the stored SQL form, with a space before the time */
        $token = Token::fromKeys(
            keys: ['2026-09-14 09:00:00.000000', '01900000-0000-7099-8000-000000000001']
        )->toString();

        /** @And a schema declaring the timestamp cursor key as a date-time and the identifier as a UUID */
        $schema = Schema::create()
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));

        /** @When building the keyset view from a request carrying that cursor */
        $keyset = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['page' => ['cursor' => $token]])
        )->keyset();

        /** @Then the keyset carries the stored timestamp as decoded */
        self::assertSame(
            ['created_at' => '2026-09-14 09:00:00.000000', 'id' => '01900000-0000-7099-8000-000000000001'],
            $keyset->cursor()
        );
    }

    public function testFromQueryWhenTieBreakerCursorValueBreaksDeclaredKindThenThrowsCursorIsInvalid(): void
    {
        /** @Given an opaque token whose identifier value is not a UUID */
        $token = Token::fromKeys(keys: ['2026-01-15T10:30:00Z', 'not-a-uuid'])->toString();

        /** @And a schema sorting by creation time, completed by a UUID identifier */
        $schema = Schema::create()
            ->sortable(fields: ['created_at'])
            ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
            ->tieBreaker(field: 'id');

        /** @Then an exception naming the kind and the tie-breaker cursor key is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('Cursor token does not match the uuid kind for cursor key <id>.');

        /** @When building the criteria from a request carrying that cursor and a client sort lacking the identifier */
        Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['sort' => '-created_at', 'page' => ['cursor' => $token]])
        );
    }

    public static function forgedValues(): array
    {
        return [
            'Text under decimal'          => ['kind' => ValueKind::DECIMAL, 'payload' => '["abc"]'],
            'Boolean under decimal'       => ['kind' => ValueKind::DECIMAL, 'payload' => '[true]'],
            'Infinity under decimal'      => ['kind' => ValueKind::DECIMAL, 'payload' => '[1e999]'],
            'Float under boolean'         => ['kind' => ValueKind::BOOLEAN, 'payload' => '[1.0]'],
            'Other digit under boolean'   => ['kind' => ValueKind::BOOLEAN, 'payload' => '[2]'],
            'Filter text under boolean'   => ['kind' => ValueKind::BOOLEAN, 'payload' => '["true"]'],
            'Whole float under integer'   => ['kind' => ValueKind::INTEGER, 'payload' => '[5.0]'],
            'Boolean under integer'       => ['kind' => ValueKind::INTEGER, 'payload' => '[true]']
        ];
    }

    public static function schemaCopies(): array
    {
        $schema = Schema::create()->cursorKey(field: 'id', valueKind: ValueKind::UUID);

        return [
            'Sortable fields'   => ['schema' => $schema->sortable(fields: ['id'])],
            'Filterable field'  => ['schema' => $schema->filterable(field: 'status', operators: [Operator::EQUAL])],
            'Maximum page size' => ['schema' => $schema->maxPerPage(maxPerPage: 50)],
            'Default page size' => ['schema' => $schema->defaultPerPage(defaultPerPage: 10)],
            'Disjunction'       => ['schema' => $schema->allowDisjunction()],
            'Tie-breaker'       => ['schema' => $schema->tieBreaker(field: 'id')]
        ];
    }

    public static function storedValues(): array
    {
        return [
            'Float under decimal'         => ['kind' => ValueKind::DECIMAL, 'key' => 9.99],
            'Large float under decimal'   => ['kind' => ValueKind::DECIMAL, 'key' => 1.5e30],
            'Integer under decimal'       => ['kind' => ValueKind::DECIMAL, 'key' => 5],
            'Text under decimal'          => ['kind' => ValueKind::DECIMAL, 'key' => '9.99'],
            'True under boolean'          => ['kind' => ValueKind::BOOLEAN, 'key' => true],
            'False under boolean'         => ['kind' => ValueKind::BOOLEAN, 'key' => false],
            'Zero under boolean'          => ['kind' => ValueKind::BOOLEAN, 'key' => 0],
            'One as text, under boolean'  => ['kind' => ValueKind::BOOLEAN, 'key' => '1'],
            'Zero as text, under boolean' => ['kind' => ValueKind::BOOLEAN, 'key' => '0']
        ];
    }

    public static function brokenOffsets(): array
    {
        return [
            'Empty text'                  => ['createdAt' => ''],
            'Four digits'                 => ['createdAt' => '2026-01-15 10:30:00+0100'],
            'Two spaces'                  => ['createdAt' => '2026-01-15 10:30:00  +01'],
            'No seconds'                  => ['createdAt' => '2026-01-15 10:30+01'],
            'Date with hours'             => ['createdAt' => '2026-01-15 +01'],
            'Trailing line break'         => ['createdAt' => "2026-01-15 10:30:00+00\n"],
            'Space and line break'        => ['createdAt' => "2026-01-15 10:30:00 +00:00\n"],
            'Before the first year, UTC'  => ['createdAt' => '0001-01-01 00:00:00+05'],
            'After the last year, in UTC' => ['createdAt' => '9999-12-31 23:59:59-03']
        ];
    }

    public static function storedOffsets(): array
    {
        return [
            'Date alone'                 => ['createdAt' => '2026-01-15'],
            'Hours and minutes'          => ['createdAt' => '2026-01-15T10:30:00+05:30'],
            'Hours only, in UTC'         => ['createdAt' => '2026-01-15 10:30:00+00'],
            'Hours only, with fraction'  => ['createdAt' => '2026-01-15 10:30:00.123456-03'],
            'After a space'              => ['createdAt' => '2026-01-15 10:30:00.1234567 -03:00'],
            'After a space, hours alone' => ['createdAt' => '2026-01-15 10:30:00 +00']
        ];
    }

    public static function untypedCursorValues(): array
    {
        return [
            'Boolean value'  => ['key' => true],
            'Floating value' => ['key' => 1.5]
        ];
    }

    public static function cursorKeyKindMismatches(): array
    {
        return [
            'UUID identifier'    => [
                'keys'      => ['2026-01-15T10:30:00Z', 'not-a-uuid'],
                'field'     => 'id',
                'valueKind' => ValueKind::UUID
            ],
            'Malformed datetime' => [
                'keys'      => ['garbage', '0b6f4a52-2c1d-4f7e-9a3b-5d8e1c2f4a6b'],
                'field'     => 'created_at',
                'valueKind' => ValueKind::DATETIME
            ],
            'Datetime too early' => [
                'keys'      => ['0000-12-31T23:59:59Z', '0b6f4a52-2c1d-4f7e-9a3b-5d8e1c2f4a6b'],
                'field'     => 'created_at',
                'valueKind' => ValueKind::DATETIME
            ]
        ];
    }
}
