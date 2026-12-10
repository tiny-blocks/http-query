<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Direction;
use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Order;
use TinyBlocks\HttpQuery\Sort;

final readonly class TieBreaker
{
    private function __construct(private ?string $field)
    {
    }

    public static function from(string $field): TieBreaker
    {
        if (str_starts_with($field, '-')) {
            throw SortExpressionIsInvalid::from(expression: $field);
        }

        return new TieBreaker(field: SortToken::from(token: $field, expression: $field)->toOrder()->field());
    }

    public static function none(): TieBreaker
    {
        return new TieBreaker(field: null);
    }

    public function matches(string $field): bool
    {
        return $this->field === $field;
    }

    public function complete(Sort $sort): Sort
    {
        if (is_null($this->field) || in_array($this->field, $sort->fields(), true)) {
            return $sort;
        }

        $direction = (array_last($sort->orders())?->direction() ?? Direction::ASCENDING);
        $tieBreaker = Order::from(field: $this->field, direction: $direction)->toExpression();
        $template = $sort->isEmpty() ? '%s%s' : '%s,%s';

        return Sort::fromExpression(expression: sprintf($template, $sort->toExpression(), $tieBreaker));
    }
}
