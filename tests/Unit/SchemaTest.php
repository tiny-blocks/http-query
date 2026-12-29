<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PreservedParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortFieldLimitIsNegative;
use TinyBlocks\HttpQuery\Exceptions\SortFieldNotAllowed;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

final class SchemaTest extends TestCase
{
    public function testCreateThenAppliesTheDefaultPageSize(): void
    {
        /** @Given a schema created with an empty contract */
        $schema = Schema::create();

        /** @When asking for a page size with no requested value */
        $actual = $schema->pageSizeFor(requested: null);

        /** @Then it returns the canonical default page size */
        self::assertSame(20, $actual);
    }

    public function testDefaultThenAppliesTheDefaultPageSize(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @When asking for a page size with no requested value */
        $actual = $schema->pageSizeFor(requested: null);

        /** @Then it returns the canonical default page size */
        self::assertSame(20, $actual);
    }

    public function testDefaultPerPageWhenLoweredThenTheCopyAppliesIt(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @When lowering the default page size and asking with no requested value */
        $actual = $schema->defaultPerPage(defaultPerPage: 5)->pageSizeFor(requested: null);

        /** @Then the lowered default page size is applied */
        self::assertSame(5, $actual);
    }

    public function testEchoedSortForWhenNoSortSubmittedThenStaysEmpty(): void
    {
        /** @Given a schema completed by the identifier and echoing it in the navigation links */
        $schema = Schema::create()
            ->tieBreaker(field: 'id')
            ->echoTieBreaker()
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at'));

        /** @When resolving the sort echoed for a request carrying no sort */
        $sort = $schema->echoedSortFor(sort: Sort::fromExpression(expression: ''));

        /** @Then the echoed sort stays empty, so the links carry no sort */
        self::assertTrue($sort->isEmpty());
    }

    public function testBoundsWhenBothAtMinimumThenAcceptsTheMinimumSize(): void
    {
        /** @Given a schema with the default and maximum page sizes lowered to the minimum */
        $schema = Schema::create()->defaultPerPage(defaultPerPage: 1)->maxPerPage(maxPerPage: 1);

        /** @When asking for a page size of one */
        $actual = $schema->pageSizeFor(requested: 1);

        /** @Then the minimum page size is accepted */
        self::assertSame(1, $actual);
    }

    public function testPageSizeForWhenAtMaximumThenReturnsTheMaximumSize(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @When asking for a page size equal to the maximum */
        $actual = $schema->pageSizeFor(requested: 100);

        /** @Then it returns the maximum page size */
        self::assertSame(100, $actual);
    }

    public function testMaxPerPageWhenRaisedThenTheCopyAcceptsTheLargerSize(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @When raising the maximum page size and asking for the larger size */
        $actual = $schema->maxPerPage(maxPerPage: 250)->pageSizeFor(requested: 250);

        /** @Then the larger size is accepted */
        self::assertSame(250, $actual);
    }

    #[DataProvider('pageSizeDeclarations')]
    public function testPageSizeForWhenNoSizeRequestedThenAppliesTheDefault(Schema $schema, int $expected): void
    {
        /** @Given a schema with its page sizes declared in some order */

        /** @When asking for the size of a request without one */
        $size = $schema->pageSizeFor(requested: null);

        /** @Then the declared default applies, or 20 bounded by the maximum when there is none */
        self::assertSame($expected, $size);
    }

    public function testSortForWhenSortCarriesTheDefaultMaximumThenAcceptsIt(): void
    {
        /** @Given ten sortable fields, the default maximum */
        $fields = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j'];

        /** @And a client sort carrying all of them */
        $sort = Sort::fromExpression(expression: implode(',', $fields));

        /** @When resolving it under a schema completed by the identifier */
        $actual = Schema::create()->sortable(fields: $fields)->tieBreaker(field: 'id')->sortFor(sort: $sort);

        /** @Then it is accepted, and the tie-breaker does not count toward the maximum */
        self::assertSame('a,b,c,d,e,f,g,h,i,j,id', $actual->toExpression());
    }

    #[DataProvider('tieBreakerCompletions')]
    public function testSortForWhenTieBreakerDeclaredThenCompletesClientSort(string $expression, string $expected): void
    {
        /** @Given a client sort expression and the effective sort expression it resolves to */

        /** @And a schema sorting by creation time and name, completed by the identifier */
        $schema = Schema::create()->sortable(fields: ['created_at', 'name'])->tieBreaker(field: 'id');

        /** @When resolving the effective sort of the client sort */
        $sort = $schema->sortFor(sort: Sort::fromExpression(expression: $expression));

        /** @Then the identifier completes the effective sort only when the client sort lacks it */
        self::assertSame($expected, $sort->toExpression());
    }

    public function testMaxPerPageWhenBelowMinimumThenThrowsPageSizeOutOfRange(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @Then an exception indicating the page size is out of range is raised */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <0> must be greater than or equal to 1.');

        /** @When lowering the maximum page size below the minimum */
        $schema->maxPerPage(maxPerPage: 0);
    }

    public function testMaxSortFieldsWhenRaisedThenTheCopyAcceptsTheLongerSort(): void
    {
        /** @Given eleven sortable fields */
        $fields = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k'];

        /** @And a client sort carrying all of them */
        $sort = Sort::fromExpression(expression: implode(',', $fields));

        /** @When resolving it under a schema that raised the maximum to eleven */
        $actual = Schema::create()->sortable(fields: $fields)->maxSortFields(maxSortFields: 11)->sortFor(sort: $sort);

        /** @Then the client sort is accepted as sent */
        self::assertSame($sort, $actual);
    }

    public function testPageSizeForWhenAboveMaximumThenThrowsPageSizeOutOfRange(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @Then an exception indicating the page size is out of range is raised */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <101> must be less than or equal to 100.');

        /** @When asking for a page size above the maximum */
        $schema->pageSizeFor(requested: 101);
    }

    public function testPageSizeForWhenWithinMaximumThenReturnsTheRequestedSize(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @When asking for a page size within the maximum */
        $actual = $schema->pageSizeFor(requested: 50);

        /** @Then it returns the requested page size */
        self::assertSame(50, $actual);
    }

    public function testSortForWhenDefaultSortRepeatsAFieldThenKeepsItAsDeclared(): void
    {
        /** @Given a schema whose own default sort names a field twice and refuses every client sort */
        $schema = Schema::create()
            ->defaultSort(sort: Sort::fromExpression(expression: 'name,-name'))
            ->maxSortFields(maxSortFields: 0);

        /** @When resolving the effective sort for a request carrying no sort */
        $actual = $schema->sortFor(sort: Sort::fromExpression(expression: ''));

        /** @Then the default sort is not subject to the rules of a client sort */
        self::assertSame('name,-name', $actual->toExpression());
    }

    public function testSortForWhenNoTieBreakerThenReturnsTheClientSortUnchanged(): void
    {
        /** @Given a schema allowing the client to sort by name and declaring no tie-breaker */
        $schema = Schema::create()->sortable(fields: ['name']);

        /** @And a client sort by name */
        $sort = Sort::fromExpression(expression: '-name');

        /** @When resolving the effective sort of the client sort */
        $actual = $schema->sortFor(sort: $sort);

        /** @Then the effective sort is the client sort itself */
        self::assertSame($sort, $actual);
    }

    #[DataProvider('sortsAboveTheMaximum')]
    public function testSortForWhenSortIsTooLongThenThrowsSortExpressionIsInvalid(
        Schema $schema,
        string $expression,
        string $message
    ): void {
        /** @Given a client sort carrying more fields than the schema accepts */

        /** @Then an exception carrying the maximum is raised as a client error */
        $this->expectException(SortExpressionIsInvalid::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage($message);

        /** @When resolving the effective sort of the client sort */
        $schema->sortFor(sort: Sort::fromExpression(expression: $expression));
    }

    #[DataProvider('tieBreakerCopies')]
    public function testTieBreakerWhenDeclaredBeforeAnotherCopyThenTheCopyKeepsIt(Schema $schema): void
    {
        /** @Given a schema copy derived after the identifier was declared as the tie-breaker */

        /** @When resolving the effective sort for a request carrying no sort */
        $sort = $schema->sortFor(sort: Sort::fromExpression(expression: ''));

        /** @Then the copy still completes the effective sort with the identifier */
        self::assertSame('id', $sort->toExpression());
    }

    public function testDefaultPerPageWhenAboveMaximumThenThrowsPageSizeOutOfRange(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @Then an exception indicating the page size is out of range is raised */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <150> must be less than or equal to 100.');

        /** @When raising the default page size above the maximum */
        $schema->defaultPerPage(defaultPerPage: 150);
    }

    public function testDefaultPerPageWhenBelowMinimumThenThrowsPageSizeOutOfRange(): void
    {
        /** @Given the default schema */
        $schema = Schema::default();

        /** @Then an exception indicating the page size is out of range is raised */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <0> must be greater than or equal to 1.');

        /** @When lowering the default page size below the minimum */
        $schema->defaultPerPage(defaultPerPage: 0);
    }

    public function testMaxSortFieldsWhenNegativeThenThrowsSortFieldLimitIsNegative(): void
    {
        /** @Given a schema with the default maximum of client sort fields */
        $schema = Schema::create();

        /** @Then an exception carrying the negative maximum is raised */
        $this->expectException(SortFieldLimitIsNegative::class);
        $this->expectExceptionMessage('Maximum of sort fields <-1> must be greater than or equal to 0.');

        /** @When a negative maximum is declared */
        $schema->maxSortFields(maxSortFields: -1);
    }

    #[DataProvider('repeatedSortFields')]
    public function testSortForWhenFieldIsRepeatedThenThrowsSortExpressionIsInvalid(
        string $expression,
        string $field
    ): void {
        /** @Given a client sort that names a field twice, in the same or in opposite directions */

        /** @And a schema sorting by creation time and name, completed by the identifier */
        $schema = Schema::create()->sortable(fields: ['created_at', 'name'])->tieBreaker(field: 'id');

        /** @Then an exception naming the repeated field is raised as a client error */
        $template = 'Sort field <%s> is repeated.';

        $this->expectException(SortExpressionIsInvalid::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage(sprintf($template, $field));

        /** @When resolving the effective sort of the client sort */
        $schema->sortFor(sort: Sort::fromExpression(expression: $expression));
    }

    #[DataProvider('maxSortFieldsCopies')]
    public function testMaxSortFieldsWhenDeclaredBeforeAnotherCopyThenTheCopyKeepsIt(Schema $schema): void
    {
        /** @Given a schema copy derived after the maximum was lowered to one field */

        /** @Then an exception carrying that maximum is raised */
        $this->expectException(SortExpressionIsInvalid::class);
        $this->expectExceptionMessage('Sort must carry at most 1 fields, but <2> were given.');

        /** @When resolving the effective sort for a client sort over two fields */
        $schema->sortFor(sort: Sort::fromExpression(expression: 'name,created_at'));
    }

    #[DataProvider('echoedTieBreakerCopies')]
    public function testEchoTieBreakerWhenDeclaredBeforeAnotherCopyThenTheCopyKeepsIt(Schema $schema): void
    {
        /** @Given a schema copy derived after the tie-breaker was declared echoed */

        /** @When resolving the sort echoed for a client sort by name */
        $sort = $schema->echoedSortFor(sort: Sort::fromExpression(expression: 'name'));

        /** @Then the copy still echoes the identifier completing the client sort */
        self::assertSame('name,id', $sort->toExpression());
    }

    #[DataProvider('invalidTieBreakers')]
    public function testTieBreakerWhenFieldIsInvalidThenThrowsSortExpressionIsInvalid(string $field): void
    {
        /** @Given a tie-breaker field that is empty, starts with a minus, or carries reserved characters */

        /** @Then an exception indicating the sort expression is invalid is raised */
        $template = 'Sort expression <%s> is invalid and could not be parsed.';

        $this->expectException(SortExpressionIsInvalid::class);
        $this->expectExceptionMessage(sprintf($template, $field));

        /** @When declaring it as the field that completes every effective sort */
        Schema::create()->tieBreaker(field: $field);
    }

    public function testEchoedSortForWhenTieBreakerEchoedThenCompletesTheSubmittedSort(): void
    {
        /** @Given a schema allowing the client to sort by creation date, echoing the identifier tie-breaker */
        $schema = Schema::create()->sortable(fields: ['created_at'])->tieBreaker(field: 'id')->echoTieBreaker();

        /** @When resolving the sort echoed for a client sort lacking the identifier */
        $sort = $schema->echoedSortFor(sort: Sort::fromExpression(expression: '-created_at'));

        /** @Then the echoed sort is completed by the identifier in the last order direction */
        self::assertSame('-created_at,-id', $sort->toExpression());
    }

    public function testEchoedSortForWhenTieBreakerNotEchoedThenReturnsTheSubmittedSort(): void
    {
        /** @Given a schema allowing the client to sort by creation date, completed by the identifier */
        $schema = Schema::create()->sortable(fields: ['created_at'])->tieBreaker(field: 'id');

        /** @And a client sort lacking the identifier */
        $submitted = Sort::fromExpression(expression: 'created_at');

        /** @When resolving the sort echoed for that client sort */
        $sort = $schema->echoedSortFor(sort: $submitted);

        /** @Then the echoed sort is the client sort exactly as sent */
        self::assertSame($submitted, $sort);
    }

    public function testSortForWhenNoClientSortThenTheTieBreakerCompletesTheDefaultSort(): void
    {
        /** @Given a schema completed by the identifier and sorted by default from the newest */
        $schema = Schema::create()
            ->tieBreaker(field: 'id')
            ->defaultSort(sort: Sort::fromExpression(expression: '-created_at'));

        /** @When resolving the effective sort for a request carrying no sort */
        $sort = $schema->sortFor(sort: Sort::fromExpression(expression: ''));

        /** @Then the default sort is completed by the identifier in its descending direction */
        self::assertSame('-created_at,-id', $sort->toExpression());
    }

    #[DataProvider('invalidNameCases')]
    public function testPreservingWhenNameIsInvalidThenThrowsPreservedParameterIsInvalid(string $name): void
    {
        /** @Given a parameter name that is empty, bracketed, or reserved */

        /** @Then an exception indicating the preserved parameter is invalid is raised */
        $template = 'Preserved parameter name <%s> is empty, bracketed, or reserved.';

        $this->expectException(PreservedParameterIsInvalid::class);
        $this->expectExceptionMessage(sprintf($template, $name));

        /** @When declaring it as a parameter every navigation URI preserves */
        Schema::create()->preserving(parameters: ['from', $name]);
    }

    public function testSortForWhenNoClientSortAndNoDefaultThenTheTieBreakerAloneAscends(): void
    {
        /** @Given a schema completed by the identifier and declaring no default sort */
        $schema = Schema::create()->tieBreaker(field: 'id');

        /** @When resolving the effective sort for a request carrying no sort */
        $sort = $schema->sortFor(sort: Sort::fromExpression(expression: ''));

        /** @Then the effective sort is the identifier alone, ascending */
        self::assertSame('id', $sort->toExpression());
    }

    public function testMaxPerPageWhenBelowTheDeclaredDefaultThenThrowsPageSizeOutOfRange(): void
    {
        /** @Given a schema that declares a default page size of 50 */
        $schema = Schema::create()->defaultPerPage(defaultPerPage: 50);

        /** @Then an exception naming that default is raised */
        $this->expectException(PageSizeOutOfRange::class);
        $this->expectExceptionMessage('Page size <50> must be less than or equal to 49.');

        /** @When lowering the maximum below it */
        $schema->maxPerPage(maxPerPage: 49);
    }

    public function testSortForWhenFieldNeitherSortableNorTieBreakerThenThrowsSortFieldNotAllowed(): void
    {
        /** @Given a schema allowing the client to sort by name, completed by the identifier */
        $schema = Schema::create()->sortable(fields: ['name'])->tieBreaker(field: 'id');

        /** @Then an exception indicating the sort field is not allowed is raised */
        $this->expectException(SortFieldNotAllowed::class);
        $this->expectExceptionMessage('<status>');

        /** @When resolving the effective sort for a client sort by an undeclared field */
        $schema->sortFor(sort: Sort::fromExpression(expression: 'id,status'));
    }

    public function testPreservedForWhenUndeclaredParameterPresentThenKeepsOnlyTheDeclaredInRequestOrder(): void
    {
        /** @Given a schema preserving the window bounds and a parameter the request omits */
        $schema = Schema::create()->preserving(parameters: ['from', 'to', 'timezone']);

        /** @When reading the preserved parameters out of query parameters carrying an undeclared one */
        $actual = $schema->preservedFor(parameters: [
            'to'    => '2026-10-31',
            'page'  => ['size' => '1'],
            'from'  => '2026-10-01',
            'debug' => 'true'
        ]);

        /** @Then only the declared parameters the request carries are kept, in the request order */
        self::assertSame('to=2026-10-31&from=2026-10-01', $actual->toQueryString());
    }

    public static function invalidNameCases(): array
    {
        return [
            'Empty'               => ['name' => ''],
            'Page family'         => ['name' => 'page'],
            'Sort parameter'      => ['name' => 'sort'],
            'Filter parameter'    => ['name' => 'filter'],
            'Opening bracket'     => ['name' => 'window['],
            'Closing bracket'     => ['name' => 'window]'],
            'Bracketed path name' => ['name' => 'window[from]']
        ];
    }

    public static function tieBreakerCopies(): array
    {
        $schema = Schema::create()->tieBreaker(field: 'id');

        return [
            'Cursor key'        => ['schema' => $schema->cursorKey(field: 'id', valueKind: ValueKind::UUID)],
            'Preserving'        => ['schema' => $schema->preserving(parameters: ['from'])],
            'Disjunction'       => ['schema' => $schema->allowDisjunction()],
            'Sortable fields'   => ['schema' => $schema->sortable(fields: ['name'])],
            'Filterable field'  => ['schema' => $schema->filterable(field: 'status', operators: [Operator::EQUAL])],
            'Maximum page size' => ['schema' => $schema->maxPerPage(maxPerPage: 50)],
            'Default page size' => ['schema' => $schema->defaultPerPage(defaultPerPage: 10)],
            'Maximum sort size' => ['schema' => $schema->maxSortFields(maxSortFields: 2)]
        ];
    }

    public static function invalidTieBreakers(): array
    {
        return [
            'Empty'              => ['field' => ''],
            'Two fields'         => ['field' => 'id,name'],
            'Leading minus'      => ['field' => '-id'],
            'Reserved character' => ['field' => 'created at'],
            'Line break'         => ['field' => "id\n"]
        ];
    }

    public static function repeatedSortFields(): array
    {
        return [
            'Same direction'       => ['expression' => 'name,name', 'field' => 'name'],
            'Opposite direction'   => ['expression' => 'created_at,name,-created_at', 'field' => 'created_at'],
            'Repeated tie-breaker' => ['expression' => 'id,-id', 'field' => 'id']
        ];
    }

    public static function maxSortFieldsCopies(): array
    {
        $schema = Schema::create()->sortable(fields: ['name', 'created_at'])->maxSortFields(maxSortFields: 1);

        return [
            'Cursor key'         => ['schema' => $schema->cursorKey(field: 'id', valueKind: ValueKind::UUID)],
            'Preserving'         => ['schema' => $schema->preserving(parameters: ['from'])],
            'Tie-breaker'        => ['schema' => $schema->tieBreaker(field: 'id')],
            'Disjunction'        => ['schema' => $schema->allowDisjunction()],
            'Default sort'       => ['schema' => $schema->defaultSort(sort: Sort::fromExpression(expression: 'name'))],
            'Sortable fields'    => ['schema' => $schema->sortable(fields: ['created_at', 'name'])],
            'Filterable field'   => ['schema' => $schema->filterable(field: 'status', operators: [Operator::EQUAL])],
            'Echoed tie-breaker' => ['schema' => $schema->echoTieBreaker()],
            'Maximum page size'  => ['schema' => $schema->maxPerPage(maxPerPage: 50)],
            'Default page size'  => ['schema' => $schema->defaultPerPage(defaultPerPage: 10)]
        ];
    }

    public static function pageSizeDeclarations(): array
    {
        $schema = Schema::create();

        return [
            'Smallest maximum alone'         => ['schema' => $schema->maxPerPage(maxPerPage: 1), 'expected' => 1],
            'Smaller maximum alone'          => ['schema' => $schema->maxPerPage(maxPerPage: 10), 'expected' => 10],
            'Larger maximum alone'           => ['schema' => $schema->maxPerPage(maxPerPage: 21), 'expected' => 20],
            'Maximum lowered and raised'     => [
                'schema'   => $schema->maxPerPage(maxPerPage: 10)->maxPerPage(maxPerPage: 50),
                'expected' => 20
            ],
            'Default after a small maximum'  => [
                'schema'   => $schema->maxPerPage(maxPerPage: 10)->defaultPerPage(defaultPerPage: 5),
                'expected' => 5
            ],
            'Default before a small maximum' => [
                'schema'   => $schema->defaultPerPage(defaultPerPage: 5)->maxPerPage(maxPerPage: 10),
                'expected' => 5
            ]
        ];
    }

    public static function sortsAboveTheMaximum(): array
    {
        $schema = Schema::create()->sortable(fields: ['name', 'created_at']);

        return [
            'Every client sort refused' => [
                'schema'     => $schema->maxSortFields(maxSortFields: 0),
                'expression' => 'name',
                'message'    => 'Sort must carry at most 0 fields, but <1> were given.'
            ],
            'Above the default maximum' => [
                'schema'     => $schema,
                'expression' => 'name,name,name,name,name,name,name,name,name,name,name',
                'message'    => 'Sort must carry at most 10 fields, but <11> were given.'
            ]
        ];
    }

    public static function tieBreakerCompletions(): array
    {
        return [
            'Tie-breaker alone'     => ['expression' => '-id', 'expected' => '-id'],
            'Tie-breaker first'     => ['expression' => 'id,-name', 'expected' => 'id,-name'],
            'Tie-breaker last'      => ['expression' => 'name,-id', 'expected' => 'name,-id'],
            'Ascending last order'  => ['expression' => '-created_at,name', 'expected' => '-created_at,name,id'],
            'Descending last order' => ['expression' => 'name,-created_at', 'expected' => 'name,-created_at,-id']
        ];
    }

    public static function echoedTieBreakerCopies(): array
    {
        $schema = Schema::create()->sortable(fields: ['name'])->echoTieBreaker()->tieBreaker(field: 'id');

        return [
            'Cursor key'        => ['schema' => $schema->cursorKey(field: 'id', valueKind: ValueKind::UUID)],
            'Preserving'        => ['schema' => $schema->preserving(parameters: ['from'])],
            'Disjunction'       => ['schema' => $schema->allowDisjunction()],
            'Default sort'      => ['schema' => $schema->defaultSort(sort: Sort::fromExpression(expression: 'name'))],
            'Sortable fields'   => ['schema' => $schema->sortable(fields: ['name'])],
            'Filterable field'  => ['schema' => $schema->filterable(field: 'status', operators: [Operator::EQUAL])],
            'Maximum page size' => ['schema' => $schema->maxPerPage(maxPerPage: 50)],
            'Default page size' => ['schema' => $schema->defaultPerPage(defaultPerPage: 10)],
            'Maximum sort size' => ['schema' => $schema->maxSortFields(maxSortFields: 2)]
        ];
    }
}
