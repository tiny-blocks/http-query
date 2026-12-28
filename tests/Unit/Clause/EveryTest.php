<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Clause;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

final class EveryTest extends TestCase
{
    public function testToWhereWhenEveryClauseIsEmptyThenIsEmpty(): void
    {
        /** @Given a conjunction without a condition */
        $every = Every::of(Fragment::of(sql: '', parameters: []));

        /** @When it is rendered as a WHERE */
        $where = $every->toWhere();

        /** @Then there is no WHERE at all */
        self::assertSame('', $where);
    }

    #[DataProvider('scopedFilters')]
    public function testOfWhenTwoFiltersCombinedThenEachKeepsItsOwnValue(
        Filters $first,
        Filters $second,
        string $sql,
        array $parameters
    ): void {
        /** @Given a tenant scope and a client filter, in either order */

        /** @When they are combined */
        $every = Every::of($first, $second);

        /** @Then every placeholder is unique and carries the value of its own clause */
        self::assertSame($sql, $every->sql());
        self::assertSame($parameters, $every->parameters());
    }

    public function testToWhereWhenAClauseHasSqlThenStartsWithTheKeyword(): void
    {
        /** @Given a conjunction of two conditions, one with a percent sign */
        $every = Every::of(
            Fragment::of(sql: 'ord.tenant = :tenant', parameters: ['tenant' => 'acme']),
            Fragment::of(sql: "ord.code LIKE 'A%'", parameters: [])
        );

        /** @When it is rendered as a WHERE */
        $where = $every->toWhere();

        /** @Then the keyword comes before the conjunction */
        self::assertSame("WHERE ord.tenant = :tenant AND ord.code LIKE 'A%'", $where);
    }

    public function testOfWhenClauseIsNestedThenItsPlaceholdersStayUnique(): void
    {
        /** @Given a conjunction of two clauses binding the same name */
        $nested = Every::of(
            Fragment::of(sql: 'a = :id', parameters: ['id' => 1]),
            Fragment::of(sql: 'b = :id', parameters: ['id' => 2])
        );

        /** @When it is combined with a third clause binding that name */
        $every = Every::of($nested, Fragment::of(sql: 'c = :id', parameters: ['id' => 3]));

        /** @Then the third name is the next free one */
        self::assertSame('a = :id AND b = :id_1 AND c = :id_2', $every->sql());
        self::assertSame(['id' => 1, 'id_1' => 2, 'id_2' => 3], $every->parameters());
    }

    public function testOfWhenClausesGivenThenJoinsTheNonEmptyOnesWithAnd(): void
    {
        /** @Given two non-empty clauses around an empty one */
        $first = Fragment::of(sql: 'pay.status = :pa', parameters: ['pa' => 'PAID']);
        $empty = Fragment::of(sql: '', parameters: []);
        $second = Fragment::of(sql: 'poc.code = :pb', parameters: ['pb' => 'checkout']);

        /** @When they are combined */
        $every = Every::of($first, $empty, $second);

        /** @Then the empty clause is dropped, the rest joined with AND, the parameters merged */
        self::assertFalse($every->isEmpty());
        self::assertSame('pay.status = :pa AND poc.code = :pb', $every->sql());
        self::assertSame(['pa' => 'PAID', 'pb' => 'checkout'], $every->parameters());
    }

    public function testOfWhenThreeClausesRepeatANameThenEachTakesAFreeOne(): void
    {
        /** @Given a clause binding a name the next two repeat */
        $clause = Fragment::of(sql: 'a = :id', parameters: ['id' => 1]);

        /** @When the three are combined */
        $every = Every::of(
            $clause,
            Fragment::of(sql: 'b = :id', parameters: ['id' => 2]),
            Fragment::of(sql: 'c = :id', parameters: ['id' => 3])
        );

        /** @Then every later clause takes the next free name */
        self::assertSame('a = :id AND b = :id_1 AND c = :id_2', $every->sql());
        self::assertSame(['id' => 1, 'id_1' => 2, 'id_2' => 3], $every->parameters());
    }

    public function testOfWhenParametersArePositionalThenTheyAreKeptInOrder(): void
    {
        /** @Given two clauses with positional parameters around a named one */
        $clauses = [
            Fragment::of(sql: 'a = ?', parameters: [1]),
            Fragment::of(sql: 'b = :b', parameters: ['b' => 2]),
            Fragment::of(sql: 'c = ?', parameters: [3])
        ];

        /** @When they are combined */
        $every = Every::of(...$clauses);

        /** @Then the positional parameters are appended in the order of the clauses */
        self::assertSame('a = ? AND b = :b AND c = ?', $every->sql());
        self::assertSame([0 => 1, 'b' => 2, 1 => 3], $every->parameters());
    }

    public function testOfWhenAllClausesAreEmptyThenYieldsAnEmptyConjunction(): void
    {
        /** @Given only empty clauses */
        $empty = Fragment::of(sql: '', parameters: []);

        /** @When they are combined */
        $every = Every::of($empty, $empty);

        /** @Then the conjunction is empty */
        self::assertTrue($every->isEmpty());
        self::assertSame('', $every->sql());
        self::assertSame([], $every->parameters());
    }

    #[DataProvider('collidingClauses')]
    public function testOfWhenALaterClauseRepeatsANameThenRenamesOnlyThatName(
        Fragment $first,
        Fragment $second,
        string $sql,
        array $parameters
    ): void {
        /** @Given two clauses whose bound names collide */

        /** @When they are combined */
        $every = Every::of($first, $second);

        /** @Then only the colliding name of the later clause is replaced by a free one */
        self::assertSame($sql, $every->sql());
        self::assertSame($parameters, $every->parameters());
    }

    public function testOfWhenSeekClausesCombinedThenEveryPlaceholderIsUnique(): void
    {
        /** @Given a keyset following a cursor */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['id']),
            request: Query::from(
                parameters: ['sort' => 'id', 'page' => ['cursor' => Token::fromKeys(keys: [7])->toString()]]
            )
        )->keyset();

        /** @And its seek predicate */
        $seek = SeekClause::from(
            keyset: $keyset,
            columns: FilterColumns::create()->plain(field: 'id', column: 'id')
        );

        /** @When it is combined with a clause that already binds the name */
        $every = Every::of(Fragment::of(sql: 'n = :seek_0', parameters: ['seek_0' => 1]), $seek);

        /** @Then the seek keeps its value under a free name */
        self::assertSame('n = :seek_0 AND id > :seek_0_1', $every->sql());
        self::assertSame(['seek_0' => 1, 'seek_0_1' => 7], $every->parameters());
    }

    public static function scopedFilters(): array
    {
        $columns = FilterColumns::create()
            ->plain(field: 'status', column: 'status')
            ->plain(field: 'tenant', column: 'tenant');
        $scope = Filters::from(columns: $columns, comparisons: [
            Comparison::of(field: 'tenant', values: ['acme'], operator: Operator::EQUAL)
        ]);
        $client = Filters::from(columns: $columns, comparisons: [
            Comparison::of(field: 'status', values: ['paid', 'open'], operator: Operator::IN),
            Comparison::of(field: 'tenant', values: ['other'], operator: Operator::NOT_EQUAL)
        ]);

        return [
            'Scope first'  => [
                'first'      => $scope,
                'second'     => $client,
                'sql'        => 'tenant = :filter_0 AND status IN (:filter_0_1, :filter_1) AND tenant <> :filter_2',
                'parameters' => [
                    'filter_0'   => 'acme',
                    'filter_0_1' => 'paid',
                    'filter_1'   => 'open',
                    'filter_2'   => 'other'
                ]
            ],
            'Client first' => [
                'first'      => $client,
                'second'     => $scope,
                'sql'        => 'status IN (:filter_0, :filter_1) AND tenant <> :filter_2 AND tenant = :filter_0_1',
                'parameters' => [
                    'filter_0'   => 'paid',
                    'filter_1'   => 'open',
                    'filter_2'   => 'other',
                    'filter_0_1' => 'acme'
                ]
            ]
        ];
    }

    public static function collidingClauses(): array
    {
        return [
            'Colon in the key'          => [
                'first'      => Fragment::of(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => Fragment::of(sql: 'b = :id', parameters: [':id' => 2]),
                'sql'        => 'a = :id AND b = :id_1',
                'parameters' => ['id' => 1, 'id_1' => 2]
            ],
            'Name repeated in the SQL'  => [
                'first'      => Fragment::of(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => Fragment::of(sql: '(b = :id OR c = :id)', parameters: ['id' => 2]),
                'sql'        => 'a = :id AND (b = :id_1 OR c = :id_1)',
                'parameters' => ['id' => 1, 'id_1' => 2]
            ],
            'Free name bound earlier'   => [
                'first'      => Fragment::of(sql: 'a IN (:id, :id_1)', parameters: ['id' => 1, 'id_1' => 2]),
                'second'     => Fragment::of(sql: 'b = :id', parameters: ['id' => 3]),
                'sql'        => 'a IN (:id, :id_1) AND b = :id_2',
                'parameters' => ['id' => 1, 'id_1' => 2, 'id_2' => 3]
            ],
            'Free name bound by itself' => [
                'first'      => Fragment::of(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => Fragment::of(sql: 'b IN (:id_1, :id)', parameters: ['id_1' => 2, 'id' => 3]),
                'sql'        => 'a = :id AND b IN (:id_1, :id_2)',
                'parameters' => ['id' => 1, 'id_1' => 2, 'id_2' => 3]
            ],
            'Cast with the same name'   => [
                'first'      => Fragment::of(sql: 'a = :date', parameters: ['date' => '2026-01-01']),
                'second'     => Fragment::of(sql: 'b::date = :date', parameters: ['date' => '2026-01-02']),
                'sql'        => 'a = :date AND b::date = :date_1',
                'parameters' => ['date' => '2026-01-01', 'date_1' => '2026-01-02']
            ],
            'Name that is a prefix'     => [
                'first'      => Fragment::of(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => Fragment::of(
                    sql: 'b = :id AND c = :id_type',
                    parameters: ['id' => 2, 'id_type' => 'x']
                ),
                'sql'        => 'a = :id AND b = :id_1 AND c = :id_type',
                'parameters' => ['id' => 1, 'id_1' => 2, 'id_type' => 'x']
            ]
        ];
    }
}
