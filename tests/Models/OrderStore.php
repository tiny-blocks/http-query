<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Models;

use PDO;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Clause\SortClause;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;
use TinyBlocks\Time\Instant;

final readonly class OrderStore
{
    private const int PAGE_CEILING = 150;

    private function __construct(string $fraction, private PDO $connection)
    {
        $template = <<<'SQL'
            CREATE TABLE orders (id INTEGER, created_at TEXT);
            INSERT INTO orders
            WITH RECURSIVE sequence(id) AS (SELECT 1 UNION ALL SELECT id + 1 FROM sequence WHERE id < 100)
            SELECT id, PRINTF('2026-02-17T10:30:%%02d', id / 10) || %s || '+00:00' FROM sequence
            SQL;

        $connection->exec(sprintf($template, $fraction));
    }

    public static function withMicroseconds(): OrderStore
    {
        return new OrderStore(
            fraction: "IIF(id % 10 = 0, '', PRINTF('.%06d', id * 102947 % 1000000))",
            connection: new PDO('sqlite::memory:')
        );
    }

    public static function withWholeSeconds(): OrderStore
    {
        return new OrderStore(fraction: "''", connection: new PDO('sqlite::memory:'));
    }

    public function columns(): FilterColumns
    {
        return FilterColumns::create()
            ->plain(field: 'id', column: 'id')
            ->plain(field: 'created_at', column: 'created_at');
    }

    public function walkedIds(int $size, string $sort): array
    {
        $ids = [];
        $token = '';
        $schema = Schema::create()
            ->sortable(fields: ['id', 'created_at'])
            ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME);
        $columns = $this->columns();
        $template = 'SELECT id, created_at FROM orders WHERE %s ORDER BY %s LIMIT %d';

        for ($visited = 0; $visited < OrderStore::PAGE_CEILING; $visited++) {
            $page = ['size' => (string)$size, 'cursor' => $token];
            $keyset = Criteria::fromQuery(
                schema: $schema,
                request: Query::from(parameters: ['sort' => $sort, 'page' => $page])
            )->keyset();
            $seek = SeekClause::from(keyset: $keyset, columns: $columns);
            $ordering = SortClause::from(orders: $keyset->orders(), columns: $columns);
            $statement = $this->connection->prepare(sprintf(
                $template,
                $seek->isEmpty() ? '1 = 1' : $seek->sql(),
                $ordering->sql(),
                $keyset->limit()->plusOne()->toInteger()
            ));
            $statement->execute($seek->parameters());
            $orders = $keyset->page(items: $statement->fetchAll(
                PDO::FETCH_FUNC,
                static fn(int $id, string $createdAt): array => [
                    'id'         => $id,
                    'created_at' => Instant::fromString(value: $createdAt)
                ]
            ));
            $ids = [...$ids, ...array_column($orders->items()->elements(), 'id')];
            $next = $orders->next();

            if (is_null($next)) {
                return $ids;
            }

            $token = $next->cursor()->toString();
        }

        return $ids;
    }

    public function orderedIds(string $sort): array
    {
        $template = 'SELECT id FROM orders ORDER BY %s';
        $ordering = SortClause::from(
            orders: Sort::fromExpression(expression: $sort)->orders(),
            columns: $this->columns()
        );

        $statement = $this->connection->prepare(sprintf($template, $ordering->sql()));
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
