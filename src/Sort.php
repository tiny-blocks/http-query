<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery;

use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Internal\SortToken;

/**
 * Ordered set of sort fields parsed from a JSON:API-style sort expression.
 *
 * <p>Fields are comma-separated and a leading minus marks descending order, for example
 * <code>-created_at,id</code>. The request order is preserved.</p>
 */
final readonly class Sort
{
    private function __construct(private array $fields, private array $orders, private string $expression)
    {
    }

    /**
     * Creates a Sort from a comma-separated sort expression.
     *
     * <p>An empty expression yields an empty Sort. A leading minus on a field marks descending
     * order, every other field is ascending.</p>
     *
     * @param string $expression The comma-separated sort expression.
     * @return Sort The parsed ordering with the request order preserved.
     * @throws SortExpressionIsInvalid If a field is empty or carries reserved characters.
     */
    public static function fromExpression(string $expression): Sort
    {
        $trimmed = trim($expression);

        if ($trimmed === '') {
            return new Sort(fields: [], orders: [], expression: '');
        }

        $orders = array_map(
            static fn(string $token): Order => SortToken::from(token: $token, expression: $expression)->toOrder(),
            explode(',', $trimmed)
        );
        $fields = array_map(static fn(Order $order): string => $order->field(), $orders);

        return new Sort(fields: $fields, orders: $orders, expression: $trimmed);
    }

    /**
     * Returns the fields of the orders in the request order.
     *
     * @return list<string> The field of each order, in the request order.
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * Returns the orders in the request order.
     *
     * @return list<Order> The orders in the request order.
     */
    public function orders(): array
    {
        return $this->orders;
    }

    /**
     * Tells whether no sort field is present.
     *
     * @return bool True when the Sort carries no order.
     */
    public function isEmpty(): bool
    {
        return $this->orders === [];
    }

    /**
     * Returns the Sort as a comma-separated sort expression.
     *
     * @return string The sort expression with a leading minus marking each descending field.
     */
    public function toExpression(): string
    {
        return $this->expression;
    }
}
