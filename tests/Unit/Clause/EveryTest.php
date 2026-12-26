<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Clause;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\ConstantSqlClause;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

final class EveryTest extends TestCase
{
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

    public function testOfWhenClauseIsNestedThenItsPlaceholdersStayUnique(): void
    {
        /** @Given a conjunction of two clauses binding the same name */
        $nested = Every::of(
            ConstantSqlClause::from(sql: 'a = :id', parameters: ['id' => 1]),
            ConstantSqlClause::from(sql: 'b = :id', parameters: ['id' => 2])
        );

        /** @When it is combined with a third clause binding that name */
        $every = Every::of($nested, ConstantSqlClause::from(sql: 'c = :id', parameters: ['id' => 3]));

        /** @Then the third name is the next free one */
        self::assertSame('a = :id AND b = :id_1 AND c = :id_2', $every->sql());
        self::assertSame(['id' => 1, 'id_1' => 2, 'id_2' => 3], $every->parameters());
    }

    public function testOfWhenClausesGivenThenJoinsTheNonEmptyOnesWithAnd(): void
    {
        /** @Given two non-empty clauses around an empty one */
        $first = ConstantSqlClause::from(sql: 'pay.status = :pa', parameters: ['pa' => 'PAID']);
        $empty = ConstantSqlClause::from(sql: '', parameters: []);
        $second = ConstantSqlClause::from(sql: 'poc.code = :pb', parameters: ['pb' => 'checkout']);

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
        $clause = ConstantSqlClause::from(sql: 'a = :id', parameters: ['id' => 1]);

        /** @When the three are combined */
        $every = Every::of(
            $clause,
            ConstantSqlClause::from(sql: 'b = :id', parameters: ['id' => 2]),
            ConstantSqlClause::from(sql: 'c = :id', parameters: ['id' => 3])
        );

        /** @Then every later clause takes the next free name */
        self::assertSame('a = :id AND b = :id_1 AND c = :id_2', $every->sql());
        self::assertSame(['id' => 1, 'id_1' => 2, 'id_2' => 3], $every->parameters());
    }

    public function testOfWhenParametersArePositionalThenTheyAreKeptInOrder(): void
    {
        /** @Given two clauses with positional parameters around a named one */
        $clauses = [
            ConstantSqlClause::from(sql: 'a = ?', parameters: [1]),
            ConstantSqlClause::from(sql: 'b = :b', parameters: ['b' => 2]),
            ConstantSqlClause::from(sql: 'c = ?', parameters: [3])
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
        $empty = ConstantSqlClause::from(sql: '', parameters: []);

        /** @When they are combined */
        $every = Every::of($empty, $empty);

        /** @Then the conjunction is empty */
        self::assertTrue($every->isEmpty());
        self::assertSame('', $every->sql());
        self::assertSame([], $every->parameters());
    }

    #[DataProvider('collidingClauses')]
    public function testOfWhenALaterClauseRepeatsANameThenRenamesOnlyThatName(
        ConstantSqlClause $first,
        ConstantSqlClause $second,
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
        $every = Every::of(ConstantSqlClause::from(sql: 'n = :seek_0', parameters: ['seek_0' => 1]), $seek);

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
                'first'      => ConstantSqlClause::from(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => ConstantSqlClause::from(sql: 'b = :id', parameters: [':id' => 2]),
                'sql'        => 'a = :id AND b = :id_1',
                'parameters' => ['id' => 1, 'id_1' => 2]
            ],
            'Name repeated in the SQL'  => [
                'first'      => ConstantSqlClause::from(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => ConstantSqlClause::from(sql: '(b = :id OR c = :id)', parameters: ['id' => 2]),
                'sql'        => 'a = :id AND (b = :id_1 OR c = :id_1)',
                'parameters' => ['id' => 1, 'id_1' => 2]
            ],
            'Free name bound earlier'   => [
                'first'      => ConstantSqlClause::from(sql: 'a IN (:id, :id_1)', parameters: ['id' => 1, 'id_1' => 2]),
                'second'     => ConstantSqlClause::from(sql: 'b = :id', parameters: ['id' => 3]),
                'sql'        => 'a IN (:id, :id_1) AND b = :id_2',
                'parameters' => ['id' => 1, 'id_1' => 2, 'id_2' => 3]
            ],
            'Free name bound by itself' => [
                'first'      => ConstantSqlClause::from(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => ConstantSqlClause::from(sql: 'b IN (:id_1, :id)', parameters: ['id_1' => 2, 'id' => 3]),
                'sql'        => 'a = :id AND b IN (:id_1, :id_2)',
                'parameters' => ['id' => 1, 'id_1' => 2, 'id_2' => 3]
            ],
            'Cast with the same name'   => [
                'first'      => ConstantSqlClause::from(sql: 'a = :date', parameters: ['date' => '2026-01-01']),
                'second'     => ConstantSqlClause::from(sql: 'b::date = :date', parameters: ['date' => '2026-01-02']),
                'sql'        => 'a = :date AND b::date = :date_1',
                'parameters' => ['date' => '2026-01-01', 'date_1' => '2026-01-02']
            ],
            'Name that is a prefix'     => [
                'first'      => ConstantSqlClause::from(sql: 'a = :id', parameters: ['id' => 1]),
                'second'     => ConstantSqlClause::from(
                    sql: 'b = :id AND c = :id_type',
                    parameters: ['id' => 2, 'id_type' => 'x']
                ),
                'sql'        => 'a = :id AND b = :id_1 AND c = :id_type',
                'parameters' => ['id' => 1, 'id_1' => 2, 'id_type' => 'x']
            ]
        ];
    }
}
