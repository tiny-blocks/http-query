<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Order;

final readonly class SortExpression
{
    private function __construct(private string $text, private array $fields, private array $orders)
    {
    }

    public static function from(string $expression): SortExpression
    {
        $text = trim($expression);

        if ($text === '') {
            return new SortExpression(text: $text, fields: [], orders: []);
        }

        $orders = array_map(
            static fn(string $token): Order => SortToken::from(token: $token, expression: $expression)->toOrder(),
            explode(',', $text)
        );
        $fields = array_map(static fn(Order $order): string => $order->field(), $orders);

        return new SortExpression(text: $text, fields: $fields, orders: $orders);
    }

    public function fields(): array
    {
        return $this->fields;
    }

    public function orders(): array
    {
        return $this->orders;
    }

    public function isEmpty(): bool
    {
        return $this->text === '';
    }

    public function toString(): string
    {
        return $this->text;
    }
}
