<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Models;

use PDO;
use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Clause\SortClause;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

final readonly class PaymentStore
{
    private const int PAGE_CEILING = 50;

    private function __construct(private PDO $connection, private array $nullPlacements)
    {
        $connection->exec(<<<'SQL'
            CREATE TABLE payments (id INTEGER, tenant TEXT, paid_at TEXT, attempts INTEGER, rating REAL);
            INSERT INTO payments
            WITH RECURSIVE sequence(id) AS (SELECT 1 UNION ALL SELECT id + 1 FROM sequence WHERE id < 40)
            SELECT id,
                   IIF(id % 5 = 0, 'other', 'acme') AS tenant,
                   IIF(id % 4 = 0, NULL, PRINTF('2026-01-%02d', id % 7 + 1)) AS paid_at,
                   IIF(id % 3 = 0, NULL, id % 2) AS attempts,
                   (id % 11) / 7.0 AS rating
            FROM sequence
            SQL);
    }

    public static function sortingNullsLowest(): PaymentStore
    {
        return new PaymentStore(
            connection: new PDO('sqlite::memory:'),
            nullPlacements: []
        );
    }

    public static function sortingNullsHighest(): PaymentStore
    {
        return new PaymentStore(
            connection: new PDO('sqlite::memory:'),
            nullPlacements: [' ASC' => ' ASC NULLS LAST', ' DESC' => ' DESC NULLS FIRST']
        );
    }

    public function columns(): FilterColumns
    {
        return FilterColumns::create()
            ->plain(field: 'id', column: 'id')
            ->plain(field: 'rating', column: 'rating')
            ->plain(field: 'tenant', column: 'tenant')
            ->plain(field: 'paid.at', column: 'paid_at')
            ->plain(field: 'attempts-made', column: 'attempts');
    }

    public function walkedIds(string $sort): array
    {
        $ids = [];
        $token = '';
        $schema = Schema::create()
            ->sortable(fields: ['id', 'rating', 'paid.at', 'attempts-made'])
            ->cursorKey(field: 'rating', valueKind: ValueKind::DECIMAL);
        $columns = $this->columns();
        $template = <<<'SQL'
            SELECT id, rating, paid_at AS "paid.at", attempts AS "attempts-made" FROM payments WHERE %s ORDER BY %s
            SQL;
        $tenant = Comparison::of(field: 'tenant', values: ['acme'], operator: Operator::EQUAL);

        for ($visited = 0; $visited < PaymentStore::PAGE_CEILING; $visited++) {
            $keyset = Criteria::fromQuery(
                schema: $schema,
                request: Query::from(parameters: ['sort' => $sort, 'page' => ['size' => '3', 'cursor' => $token]])
            )->keyset();
            $seek = $this->nullPlacements === []
                ? SeekClause::from(keyset: $keyset, columns: $columns)
                : SeekClause::withNullsHighest(keyset: $keyset, columns: $columns);
            $where = Every::of(Filters::from(columns: $columns, comparisons: [$tenant]), $seek);
            $ordering = SortClause::from(orders: $keyset->orders(), columns: $columns);
            $statement = $this->connection->prepare(
                sprintf($template, $where->sql(), strtr($ordering->sql(), $this->nullPlacements))
            );
            $statement->execute($where->parameters());
            $page = $keyset->page(items: $statement->fetchAll(PDO::FETCH_ASSOC));
            $ids = [...$ids, ...array_column($page->items()->toArray(), 'id')];
            $next = $page->next();

            if (is_null($next)) {
                return $ids;
            }

            $token = $next->cursor()->toString();
        }

        return $ids;
    }

    public function orderedIds(string $sort): array
    {
        $template = 'SELECT id FROM payments WHERE tenant = \'acme\' ORDER BY %s';
        $ordering = SortClause::from(
            orders: Sort::fromExpression(expression: $sort)->orders(),
            columns: $this->columns()
        );

        $statement = $this->connection->prepare(
            sprintf($template, strtr($ordering->sql(), $this->nullPlacements))
        );
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function paymentsAsObjects(): array
    {
        $statement = $this->connection->prepare('SELECT id, paid_at FROM payments WHERE id IN (3, 4) ORDER BY id');
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_OBJ);
    }
}
