<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Cursor\Criteria as CursorCriteria;
use TinyBlocks\HttpQuery\Cursor\Pagination as CursorPagination;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\Exceptions\FilterColumnNotMapped;
use TinyBlocks\HttpQuery\Exceptions\FilterExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\FilterFieldNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\FilterOperatorNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\FilterShapeNotSupported;
use TinyBlocks\HttpQuery\Exceptions\FilterValueNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\OffsetOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PageMemberNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\PageNumberOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PageParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PreservedParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortFieldLimitIsNegative;
use TinyBlocks\HttpQuery\Exceptions\SortFieldNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\SortIsRequired;
use TinyBlocks\HttpQuery\Exceptions\TotalIsNegative;
use TinyBlocks\HttpQuery\Offset\Criteria as OffsetCriteria;
use TinyBlocks\HttpQuery\Offset\Pagination as OffsetPagination;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

final class FailureCodeTest extends TestCase
{
    private Schema $schema;

    protected function setUp(): void
    {
        $this->schema = Schema::create()
            ->sortable(fields: ['id'])
            ->cursorKey(field: 'id', valueKind: ValueKind::INTEGER)
            ->filterable(field: 'total', operators: [Operator::EQUAL], valueKind: ValueKind::INTEGER)
            ->preserving(parameters: ['from']);
    }

    #[DataProvider('serverMistakes')]
    public function testServerMistakeWhenRaisedThenTheCodeIsNotAClientError(string $exception, Closure $mistake): void
    {
        /** @Given a mistake in the code that declares or renders the query contract */

        /** @Then the exception carries no client error code */
        $this->expectException($exception);
        $this->expectExceptionCode(0);

        /** @When the mistake is made */
        $mistake();
    }

    #[DataProvider('refusedFields')]
    public function testCriteriaWhenAFieldIsRefusedThenTheExceptionCarriesIt(
        string $field,
        array $parameters,
        string $exception
    ): void {
        /** @Given a schema that also declares the accepted values of a field */
        $schema = $this->schema->filterable(
            field: 'status',
            operators: [Operator::EQUAL],
            allowedValues: ['paid']
        );

        /** @And a request that breaks what is declared for a field */
        $request = Query::from(parameters: $parameters);

        try {
            /** @When the criteria are parsed from the request */
            OffsetCriteria::fromQuery(schema: $schema, request: $request);

            self::fail('The request was expected to be refused.');
        } catch (
            FilterFieldNotAllowed | FilterOperatorNotAllowed | FilterValueNotAllowed | SortFieldNotAllowed $failure
        ) {
            /** @Then the exception is the one of that mistake */
            self::assertSame($exception, $failure::class);

            /** @And it tells the field without the message */
            self::assertSame($field, $failure->field());
        }
    }

    #[DataProvider('refusedCursors')]
    public function testCursorCriteriaWhenCursorIsRefusedThenTheCodeIsBadRequest(
        mixed $cursor,
        string $message
    ): void {
        /** @Given a request carrying a cursor the endpoint cannot follow */
        $request = Query::from(parameters: ['sort' => 'id', 'page' => ['cursor' => $cursor]]);

        /** @Then the exception carries the Bad Request code */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage($message);

        /** @When the cursor criteria are parsed from the request */
        CursorCriteria::fromQuery(schema: $this->schema, request: $request);
    }

    #[DataProvider('clientMistakes')]
    public function testCursorCriteriaWhenRequestIsRefusedThenTheCodeIsBadRequest(
        array $parameters,
        string $exception,
        string $message
    ): void {
        /** @Given a request that breaks the query contract */
        $request = Query::from(parameters: $parameters);

        /** @Then the exception carries the Bad Request code */
        $this->expectException($exception);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage($message);

        /** @When the cursor criteria are parsed from the request */
        CursorCriteria::fromQuery(schema: $this->schema, request: $request);
    }

    #[DataProvider('clientMistakes')]
    public function testOffsetCriteriaWhenRequestIsRefusedThenTheCodeIsBadRequest(
        array $parameters,
        string $exception,
        string $message
    ): void {
        /** @Given a request that breaks the query contract */
        $request = Query::from(parameters: $parameters);

        /** @Then the exception carries the Bad Request code */
        $this->expectException($exception);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage($message);

        /** @When the offset criteria are parsed from the request */
        OffsetCriteria::fromQuery(schema: $this->schema, request: $request);
    }

    #[DataProvider('refusedPageMembers')]
    public function testCriteriaWhenAMemberOfThePageIsUnknownThenTheCodeIsBadRequest(
        array $page,
        string $message,
        Closure $criteria
    ): void {
        /** @Given a request whose page has a member that the endpoint does not read */
        $request = Query::from(parameters: ['sort' => 'id', 'page' => $page]);

        /** @Then the members that the endpoint reads are named, without the one of the request */
        $this->expectException(PageMemberNotAllowed::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage($message);

        /** @When the criteria are parsed from the request */
        $criteria($this->schema, $request);
    }

    #[DataProvider('refusedPageNumbers')]
    public function testOffsetCriteriaWhenPageNumberIsRefusedThenTheCodeIsBadRequest(
        mixed $number,
        string $message
    ): void {
        /** @Given a request carrying a page number the endpoint cannot serve */
        $request = Query::from(parameters: ['page' => ['number' => $number]]);

        /** @Then the exception carries the Bad Request code */
        $this->expectException(PageNumberOutOfRange::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage($message);

        /** @When the offset criteria are parsed from the request */
        OffsetCriteria::fromQuery(schema: $this->schema, request: $request);
    }

    public static function refusedFields(): array
    {
        return [
            'Undeclared operator'          => [
                'field'      => 'status',
                'parameters' => ['filter' => 'status!=paid'],
                'exception'  => FilterOperatorNotAllowed::class
            ],
            'Value of another kind'        => [
                'field'      => 'total',
                'parameters' => ['filter' => 'total==x'],
                'exception'  => FilterValueNotAllowed::class
            ],
            'Undeclared sort field'        => [
                'field'      => 'name',
                'parameters' => ['sort' => '-name'],
                'exception'  => SortFieldNotAllowed::class
            ],
            'Undeclared filter field'      => [
                'field'      => "na\tme",
                'parameters' => ['filter' => "na\tme==x"],
                'exception'  => FilterFieldNotAllowed::class
            ],
            'Value that is not in the list' => [
                'field'      => 'status',
                'parameters' => ['filter' => 'status==open'],
                'exception'  => FilterValueNotAllowed::class
            ]
        ];
    }

    public static function clientMistakes(): array
    {
        $filter = 'Filter expression is invalid and could not be parsed.';
        $malformedSize = 'Page size must be an integer.';

        return [
            'Plain page'              => [
                'parameters' => ['page' => '3'],
                'exception'  => PageParameterIsInvalid::class,
                'message'    => 'Page must be given as page[size], page[number], or page[cursor].'
            ],
            'Page as a list'          => [
                'parameters' => ['page' => ['3']],
                'exception'  => PageParameterIsInvalid::class,
                'message'    => 'Page must be given as page[size], page[number], or page[cursor].'
            ],
            'Sort as a list'          => [
                'parameters' => ['sort' => ['id']],
                'exception'  => SortExpressionIsInvalid::class,
                'message'    => 'Sort must be a single comma-separated expression.'
            ],
            'Malformed sort'          => [
                'parameters' => ['sort' => 'id,,id'],
                'exception'  => SortExpressionIsInvalid::class,
                'message'    => 'Sort expression <id,,id> is invalid and could not be parsed.'
            ],
            'Filter as a map'         => [
                'parameters' => ['filter' => ['total' => '1']],
                'exception'  => FilterExpressionIsInvalid::class,
                'message'    => $filter
            ],
            'Page size of zero'       => [
                'parameters' => ['page' => ['size' => '0']],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => 'Page size <0> must be greater than or equal to 1.'
            ],
            'Malformed filter'        => [
                'parameters' => ['filter' => 'total=='],
                'exception'  => FilterExpressionIsInvalid::class,
                'message'    => $filter
            ],
            'Page size as a list'     => [
                'parameters' => ['page' => ['size' => ['10']]],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => $malformedSize
            ],
            'Signed page size'        => [
                'parameters' => ['page' => ['size' => '+5']],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => $malformedSize
            ],
            'Decimal page size'       => [
                'parameters' => ['page' => ['size' => '2.9']],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => $malformedSize
            ],
            'Page size and text'      => [
                'parameters' => ['page' => ['size' => '10abc']],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => $malformedSize
            ],
            'Page size and a newline' => [
                'parameters' => ['page' => ['size' => "10\n"]],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => $malformedSize
            ],
            'Text before page size'   => [
                'parameters' => ['page' => ['size' => 'a10']],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => $malformedSize
            ],
            'Page size too large'     => [
                'parameters' => ['page' => ['size' => '99999999999999999999']],
                'exception'  => PageSizeOutOfRange::class,
                'message'    => 'must be less than or equal to 100.'
            ],
            'Undeclared sort field'   => [
                'parameters' => ['sort' => 'name'],
                'exception'  => SortFieldNotAllowed::class,
                'message'    => 'Sort field <name> is not allowed.'
            ],
            'Undeclared filter field' => [
                'parameters' => ['filter' => 'name==x'],
                'exception'  => FilterFieldNotAllowed::class,
                'message'    => '<name>'
            ],
            'Undeclared operator'     => [
                'parameters' => ['filter' => 'total!=1'],
                'exception'  => FilterOperatorNotAllowed::class,
                'message'    => '<total>'
            ],
            'Value of another kind'   => [
                'parameters' => ['filter' => 'total==x'],
                'exception'  => FilterValueNotAllowed::class,
                'message'    => '<total>'
            ],
            'Undeclared disjunction'  => [
                'parameters' => ['filter' => 'total==1,total==2'],
                'exception'  => FilterShapeNotSupported::class,
                'message'    => 'ilter'
            ],
            'Preserved parameter'     => [
                'parameters' => ['from' => 7],
                'exception'  => PreservedParameterIsInvalid::class,
                'message'    => 'Preserved parameter <from> must be a string or a nested array of strings.'
            ]
        ];
    }

    public static function refusedCursors(): array
    {
        $message = 'Cursor token is invalid and could not be decoded.';

        return [
            'Cursor as a list'     => ['cursor' => ['WzVd'], 'message' => $message],
            'Cursor with a space'  => ['cursor' => 'WzVd ', 'message' => $message],
            'Key of another kind'  => [
                'cursor'  => Token::fromKeys(keys: ['x'])->toString(),
                'message' => 'Cursor token does not match the integer kind for cursor key <id>.'
            ],
            'Issued for a reverse' => [
                'cursor'  => Token::fromKeys(keys: [5])
                    ->boundTo(sort: Sort::fromExpression(expression: '-id'))
                    ->toString(),
                'message' => 'Cursor token was issued for another sort.'
            ]
        ];
    }

    public static function serverMistakes(): array
    {
        $schema = Schema::create();

        return [
            'Sort is required'           => [
                'exception' => SortIsRequired::class,
                'mistake'   => static fn() => CursorCriteria::fromQuery(
                    schema: $schema,
                    request: Query::from(parameters: [])
                )->keyset()
            ],
            'Total is negative'          => [
                'exception' => TotalIsNegative::class,
                'mistake'   => static fn() => OffsetCriteria::fromQuery(
                    schema: $schema,
                    request: Query::from(parameters: [])
                )->page(items: [], total: -1)
            ],
            'Cursor is not encodable'    => [
                'exception' => CursorIsNotEncodable::class,
                'mistake'   => static fn() => Token::fromKeys(keys: [NAN])->toString()
            ],
            'Declared sort limit'        => [
                'exception' => SortFieldLimitIsNegative::class,
                'mistake'   => static fn() => $schema->maxSortFields(maxSortFields: -1)
            ],
            'Offset out of range'        => [
                'exception' => OffsetOutOfRange::class,
                'mistake'   => static fn() => OffsetPagination::fromOffset(limit: 10, offset: -1)
            ],
            'Column is not mapped'       => [
                'exception' => FilterColumnNotMapped::class,
                'mistake'   => static fn() => FilterColumns::create()->for(field: 'id')
            ],
            'Declared sort malformed'    => [
                'exception' => SortExpressionIsInvalid::class,
                'mistake'   => static fn() => Sort::fromExpression(expression: 'id,')
            ],
            'Rendered page size of zero' => [
                'exception' => PageSizeOutOfRange::class,
                'mistake'   => static fn() => CursorPagination::from(cursor: Token::none(), perPage: 0)
            ],
            'Rendered page of zero'      => [
                'exception' => PageNumberOutOfRange::class,
                'mistake'   => static fn() => OffsetPagination::fromPage(page: 0, perPage: 10)
            ],
            'Preserved value malformed'  => [
                'exception' => PreservedParameterIsInvalid::class,
                'mistake'   => static fn() => PreservedParameters::from(parameters: ['from' => 7])
            ],
            'Rendered page too large'    => [
                'exception' => PageNumberOutOfRange::class,
                'mistake'   => static fn() => OffsetPagination::fromPage(page: PHP_INT_MAX, perPage: 10)
            ],
            'Declared default too large' => [
                'exception' => PageSizeOutOfRange::class,
                'mistake'   => static fn() => $schema->defaultPerPage(defaultPerPage: 101)
            ],
            'Declared name is reserved'  => [
                'exception' => PreservedParameterIsInvalid::class,
                'mistake'   => static fn() => $schema->preserving(parameters: ['page'])
            ]
        ];
    }

    public static function refusedPageMembers(): array
    {
        $cursor = CursorCriteria::fromQuery(...);
        $offset = OffsetCriteria::fromQuery(...);
        $cursorMembers = 'Page accepts only page[size] and page[cursor].';
        $offsetMembers = 'Page accepts only page[size] and page[number].';

        return [
            'Number of a cursor page'          => [
                'page'     => ['number' => '2'],
                'message'  => $cursorMembers,
                'criteria' => $cursor
            ],
            'Cursor of an offset page'         => [
                'page'     => ['cursor' => 'WzVd'],
                'message'  => $offsetMembers,
                'criteria' => $offset
            ],
            'Unknown member of a cursor page'  => [
                'page'     => ['size' => '10', 'limit' => '10'],
                'message'  => $cursorMembers,
                'criteria' => $cursor
            ],
            'Unknown member of an offset page' => [
                'page'     => ['size' => '10', 'number' => '1', 'limit' => '10'],
                'message'  => $offsetMembers,
                'criteria' => $offset
            ]
        ];
    }

    public static function refusedPageNumbers(): array
    {
        return [
            'Zero'                  => [
                'number'  => '0',
                'message' => 'Page number <0> must be greater than or equal to 1.'
            ],
            'Text'                  => ['number' => 'abc', 'message' => 'Page number must be an integer.'],
            'List'                  => ['number' => ['1'], 'message' => 'Page number must be an integer.'],
            'Beyond the last'       => [
                'number'  => '99999999999999999999',
                'message' => 'must be less than or equal to 461168601842738791.'
            ],
            'Number and other text' => ['number' => '1x', 'message' => 'Page number must be an integer.']
        ];
    }
}
