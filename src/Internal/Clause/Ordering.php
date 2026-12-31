<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Order;

final readonly class Ordering
{
    private function __construct(private string $sql)
    {
    }

    public static function from(FilterColumns $columns, Order ...$orders): Ordering
    {
        $template = '%s %s';
        $terms = array_map(
            static fn(Order $order): string => sprintf(
                $template,
                $columns->for(field: $order->field())->column(),
                $order->direction()->sqlKeyword()
            ),
            $orders
        );

        return new Ordering(sql: implode(', ', $terms));
    }

    public function toString(): string
    {
        return $this->sql;
    }
}
