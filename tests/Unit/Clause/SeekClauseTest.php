<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Clause;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\PaymentStore;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

final class SeekClauseTest extends TestCase
{
    #[DataProvider('keysWithNullsLowest')]
    public function testFromWhenKeyGivenThenFollowsNullsSortedLowest(
        string $sort,
        array $keys,
        string $sql,
        array $parameters
    ): void {
        /** @Given a sort, the cursor keys, and the predicate that continues them when nulls sort lowest */

        /** @And a keyset following those keys */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['a', 'b', 'c']),
            request: Query::from(
                parameters: ['sort' => $sort, 'page' => ['cursor' => Token::fromKeys(keys: $keys)->toString()]]
            )
        )->keyset();

        /** @When the seek predicate is assembled */
        $seek = SeekClause::from(
            keyset: $keyset,
            columns: FilterColumns::create()
                ->plain(field: 'a', column: 'a')
                ->plain(field: 'b', column: 'b')
                ->plain(field: 'c', column: 'c')
        );

        /** @Then the predicate selects the rows after the cursor in that order */
        self::assertSame($sql, $seek->sql());
        self::assertSame($parameters, $seek->parameters());
        self::assertFalse($seek->isEmpty());
    }

    #[DataProvider('walkedSorts')]
    public function testFromWhenEveryPageIsWalkedThenNoRowIsLostOrRepeated(string $sort): void
    {
        /** @Given a store with null keys that sorts nulls lowest */
        $store = PaymentStore::sortingNullsLowest();

        /** @When walking every page of a tenant in steps of three */
        $walked = $store->walkedIds(sort: $sort);

        /** @Then the identifiers are those of a single ordered read */
        self::assertCount(32, $walked);
        self::assertSame($store->orderedIds(sort: $sort), $walked);
    }

    public function testFromWhenNoIncomingCursorThenYieldsAnEmptyPredicate(): void
    {
        /** @Given a keyset over a sort with no incoming cursor */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['id', 'created_at']),
            request: Query::from(parameters: ['sort' => '-created_at,id', 'page' => ['size' => '2']])
        )->keyset();

        /** @When the seek predicate is assembled */
        $seek = SeekClause::from(
            keyset: $keyset,
            columns: FilterColumns::create()
                ->wrapped(field: 'id', column: 'pay.id', binding: 'UUID_TO_BIN(%s)')
                ->plain(field: 'created_at', column: 'pay.created_at')
        );

        /** @Then the predicate and its parameters are empty */
        self::assertTrue($seek->isEmpty());
        self::assertSame('', $seek->sql());
        self::assertSame([], $seek->parameters());
    }

    public function testFromWhenAForgedCursorCarriesInfinityThenBindsItAsItIs(): void
    {
        /** @Given a token written by a client whose number is above every floating point one */
        $token = rtrim(strtr(base64_encode('[1e999]'), '+/', '-_'), '=');

        /** @And a keyset following it */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['a']),
            request: Query::from(parameters: ['sort' => 'a', 'page' => ['cursor' => $token]])
        )->keyset();

        /** @When the seek predicate is assembled */
        $seek = SeekClause::from(keyset: $keyset, columns: FilterColumns::create()->plain(field: 'a', column: 'a'));

        /** @Then the parameter is the number itself */
        self::assertSame(['seek_0' => INF], $seek->parameters());
    }

    #[DataProvider('keysWithNullsHighest')]
    public function testWithNullsHighestWhenKeyGivenThenFollowsNullsSortedHighest(
        string $sort,
        array $keys,
        string $sql,
        array $parameters
    ): void {
        /** @Given a sort, the cursor keys, and the predicate that continues them when nulls sort highest */

        /** @And a keyset following those keys */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['a', 'b']),
            request: Query::from(
                parameters: ['sort' => $sort, 'page' => ['cursor' => Token::fromKeys(keys: $keys)->toString()]]
            )
        )->keyset();

        /** @When the seek predicate is assembled for a database that sorts nulls highest */
        $seek = SeekClause::withNullsHighest(
            keyset: $keyset,
            columns: FilterColumns::create()->plain(field: 'a', column: 'a')->plain(field: 'b', column: 'b')
        );

        /** @Then the predicate selects the rows after the cursor in that order */
        self::assertSame($sql, $seek->sql());
        self::assertSame($parameters, $seek->parameters());
    }

    public function testFromWhenSingleDescendingOrderThenSelectsRowsBelowTheCursor(): void
    {
        /** @Given an opaque cursor anchored on a creation timestamp */
        $token = Token::fromKeys(keys: ['2026-01-15T10:30:00Z'])->toString();

        /** @And a keyset descending by that single field following the cursor */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['created_at']),
            request: Query::from(
                parameters: ['sort' => '-created_at', 'page' => ['cursor' => $token, 'size' => '2']]
            )
        )->keyset();

        /** @When the seek predicate is assembled */
        $seek = SeekClause::from(
            keyset: $keyset,
            columns: FilterColumns::create()->plain(field: 'created_at', column: 'pay.created_at')
        );

        /** @Then the predicate selects rows below the cursor and the null ones the database sorts after them */
        self::assertSame('(pay.created_at < :seek_0 OR pay.created_at IS NULL)', $seek->sql());
        self::assertSame(['seek_0' => '2026-01-15T10:30:00Z'], $seek->parameters());
    }

    public function testFromWhenFieldNamesCarryDotsAndHyphensThenPlaceholdersStayValid(): void
    {
        /** @Given a keyset over a dotted and a hyphenated field following a cursor */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['paid.at', 'attempts-made']),
            request: Query::from(
                parameters: [
                    'sort' => 'paid.at,attempts-made',
                    'page' => ['cursor' => Token::fromKeys(keys: ['2026-01-15', 3])->toString()]
                ]
            )
        )->keyset();

        /** @When the seek predicate is assembled */
        $seek = SeekClause::from(
            keyset: $keyset,
            columns: FilterColumns::create()
                ->plain(field: 'paid.at', column: 'paid_at')
                ->plain(field: 'attempts-made', column: 'attempts')
        );

        /** @Then the placeholders are named after the position of the key, never after the field */
        self::assertSame(
            '(paid_at >= :seek_start AND (paid_at > :seek_0 OR (paid_at = :seek_1 AND attempts > :seek_2)))',
            $seek->sql()
        );
        self::assertSame(
            ['seek_start' => '2026-01-15', 'seek_0' => '2026-01-15', 'seek_1' => '2026-01-15', 'seek_2' => 3],
            $seek->parameters()
        );
    }

    public function testFromWhenMultipleOrdersThenNestsEachKeyUnderTheTieOfThePrevious(): void
    {
        /** @Given an opaque cursor anchored on a creation timestamp and an identifier */
        $token = Token::fromKeys(keys: ['2026-01-15T10:30:00Z', '01900000-0000-7099-8000-000000000001'])->toString();

        /** @And a keyset descending by creation time then ascending by identifier following the cursor */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['id', 'created_at']),
            request: Query::from(
                parameters: ['sort' => '-created_at,id', 'page' => ['cursor' => $token, 'size' => '2']]
            )
        )->keyset();

        /** @When the seek predicate is assembled */
        $seek = SeekClause::from(
            keyset: $keyset,
            columns: FilterColumns::create()
                ->wrapped(field: 'id', column: 'pay.id', binding: 'UUID_TO_BIN(%s)')
                ->plain(field: 'created_at', column: 'pay.created_at')
        );

        /** @Then earlier keys are tied with equality while the next key is sought by its direction */
        $template = '(%s OR %s)';

        self::assertSame(
            sprintf(
                $template,
                '(pay.created_at < :seek_0 OR pay.created_at IS NULL)',
                '(pay.created_at = :seek_1 AND pay.id > UUID_TO_BIN(:seek_2))'
            ),
            $seek->sql()
        );

        /** @And each placeholder is bound once, under a name of its own */
        self::assertSame(
            [
                'seek_0' => '2026-01-15T10:30:00Z',
                'seek_1' => '2026-01-15T10:30:00Z',
                'seek_2' => '01900000-0000-7099-8000-000000000001'
            ],
            $seek->parameters()
        );
    }

    #[DataProvider('walkedSorts')]
    public function testWithNullsHighestWhenEveryPageIsWalkedThenNoRowIsLostOrRepeated(string $sort): void
    {
        /** @Given a store with null keys that sorts nulls highest */
        $store = PaymentStore::sortingNullsHighest();

        /** @When walking every page of a tenant in steps of three */
        $walked = $store->walkedIds(sort: $sort);

        /** @Then the identifiers are those of a single ordered read */
        self::assertCount(32, $walked);
        self::assertSame($store->orderedIds(sort: $sort), $walked);
    }

    public function testWithNullsHighestWhenNoIncomingCursorThenYieldsAnEmptyPredicate(): void
    {
        /** @Given a keyset with no incoming cursor */
        $keyset = Criteria::fromQuery(
            schema: Schema::create()->sortable(fields: ['id']),
            request: Query::from(parameters: ['sort' => 'id'])
        )->keyset();

        /** @When the seek predicate is assembled for a database that sorts nulls highest */
        $seek = SeekClause::withNullsHighest(
            keyset: $keyset,
            columns: FilterColumns::create()->plain(field: 'id', column: 'id')
        );

        /** @Then the predicate is empty */
        self::assertTrue($seek->isEmpty());
        self::assertSame([], $seek->parameters());
    }

    public static function walkedSorts(): array
    {
        return [
            'Identifier alone'         => ['sort' => '-id'],
            'Nullable ascending'       => ['sort' => 'paid.at,id'],
            'Nullable descending'      => ['sort' => '-paid.at,-id'],
            'Nullable mixed'           => ['sort' => '-paid.at,id'],
            'Two nullable ascending'   => ['sort' => 'paid.at,attempts-made,id'],
            'Two nullable descending'  => ['sort' => '-attempts-made,-paid.at,-id'],
            'Two nullable, both sides' => ['sort' => 'attempts-made,-paid.at,id'],
            'Floating point ascending' => ['sort' => 'rating,id'],
            'Floating point reversed'  => ['sort' => '-rating,id']
        ];
    }

    public static function keysWithNullsLowest(): array
    {
        return [
            'Alone, ascending'         => [
                'sort'       => 'a',
                'keys'       => [null],
                'sql'        => 'a IS NOT NULL',
                'parameters' => []
            ],
            'Alone, descending'        => [
                'sort'       => '-a',
                'keys'       => [null],
                'sql'        => '1 = 0',
                'parameters' => []
            ],
            'First, ascending'         => [
                'sort'       => 'a,b',
                'keys'       => [null, 7],
                'sql'        => '(a IS NOT NULL OR (a IS NULL AND b > :seek_2))',
                'parameters' => ['seek_2' => 7]
            ],
            'First, descending'        => [
                'sort'       => '-a,b',
                'keys'       => [null, 7],
                'sql'        => '(a IS NULL AND b > :seek_2)',
                'parameters' => ['seek_2' => 7]
            ],
            'Last, ascending'          => [
                'sort'       => 'a,b',
                'keys'       => [7, null],
                'sql'        => '(a >= :seek_start AND (a > :seek_0 OR (a = :seek_1 AND b IS NOT NULL)))',
                'parameters' => ['seek_start' => 7, 'seek_0' => 7, 'seek_1' => 7]
            ],
            'Last, descending'         => [
                'sort'       => 'a,-b',
                'keys'       => [7, null],
                'sql'        => 'a > :seek_0',
                'parameters' => ['seek_0' => 7]
            ],
            'Middle, ascending'        => [
                'sort'       => 'a,b,c',
                'keys'       => [1, null, 3],
                'sql'        => implode(' ', [
                    '(a >= :seek_start AND',
                    '(a > :seek_0 OR (a = :seek_1 AND (b IS NOT NULL OR (b IS NULL AND c > :seek_4)))))'
                ]),
                'parameters' => ['seek_start' => 1, 'seek_0' => 1, 'seek_1' => 1, 'seek_4' => 3]
            ],
            'No null, three keys'      => [
                'sort'       => 'a,b,c',
                'keys'       => [1, 2, 3],
                'sql'        => implode(' ', [
                    '(a >= :seek_start AND',
                    '(a > :seek_0 OR (a = :seek_1 AND (b > :seek_2 OR (b = :seek_3 AND c > :seek_4)))))'
                ]),
                'parameters' => [
                    'seek_start' => 1,
                    'seek_0'     => 1,
                    'seek_1'     => 1,
                    'seek_2'     => 2,
                    'seek_3'     => 2,
                    'seek_4'     => 3
                ]
            ],
            'Every key, descending'    => [
                'sort'       => '-a,-b',
                'keys'       => [null, null],
                'sql'        => '1 = 0',
                'parameters' => []
            ],
            'Boolean, true'            => [
                'sort'       => '-a',
                'keys'       => [true],
                'sql'        => '(a < :seek_0 OR a IS NULL)',
                'parameters' => ['seek_0' => '1']
            ],
            'Boolean, false'           => [
                'sort'       => '-a',
                'keys'       => [false],
                'sql'        => '(a < :seek_0 OR a IS NULL)',
                'parameters' => ['seek_0' => '0']
            ],
            'Floating point'           => [
                'sort'       => '-a',
                'keys'       => [(0.1 + 0.2)],
                'sql'        => '(a < :seek_0 OR a IS NULL)',
                'parameters' => ['seek_0' => '0.30000000000000004']
            ]
        ];
    }

    public static function keysWithNullsHighest(): array
    {
        return [
            'Null, ascending'      => [
                'sort'       => 'a',
                'keys'       => [null],
                'sql'        => '1 = 0',
                'parameters' => []
            ],
            'Null, descending'     => [
                'sort'       => '-a,b',
                'keys'       => [null, 7],
                'sql'        => '(a IS NOT NULL OR (a IS NULL AND (b > :seek_2 OR b IS NULL)))',
                'parameters' => ['seek_2' => 7]
            ],
            'Not null, ascending'  => [
                'sort'       => 'a',
                'keys'       => [7],
                'sql'        => '(a > :seek_0 OR a IS NULL)',
                'parameters' => ['seek_0' => 7]
            ],
            'Not null, descending' => [
                'sort'       => '-a',
                'keys'       => [7],
                'sql'        => 'a < :seek_0',
                'parameters' => ['seek_0' => 7]
            ],
            'Two keys, descending'  => [
                'sort'       => '-a,-b',
                'keys'       => [7, 9],
                'sql'        => '(a <= :seek_start AND (a < :seek_0 OR (a = :seek_1 AND b < :seek_2)))',
                'parameters' => ['seek_start' => 7, 'seek_0' => 7, 'seek_1' => 7, 'seek_2' => 9]
            ]
        ];
    }
}
