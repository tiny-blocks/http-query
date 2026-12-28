<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Direction;

final readonly class SeekKey
{
    private function __construct(
        private mixed $value,
        private FilterColumn $column,
        private Direction $direction,
        private NullOrder $nullOrder
    ) {
    }

    public static function from(mixed $value, FilterColumn $column, Direction $direction, NullOrder $nullOrder): SeekKey
    {
        $bound = match (true) {
            is_bool($value)                       => (string)(int)$value,
            is_float($value) && is_finite($value) => json_encode($value),
            default                               => $value
        };

        return new SeekKey(value: $bound, column: $column, direction: $direction, nullOrder: $nullOrder);
    }

    public function tie(Placeholder $placeholder): Fragment
    {
        if (is_null($this->value)) {
            $template = '%s IS NULL';

            return Fragment::of(sql: sprintf($template, $this->column->column()), parameters: []);
        }

        $template = '%s = %s';

        return Fragment::of(
            sql: sprintf($template, $this->column->column(), $placeholder->boundTo(column: $this->column)),
            parameters: [$placeholder->name => $this->value]
        );
    }

    public function reach(Placeholder $placeholder): Fragment
    {
        if (is_null($this->value) || !$this->nullOrder->comesFirst(direction: $this->direction)) {
            return Fragment::of(sql: '', parameters: []);
        }

        $template = '%s %s= %s';

        return Fragment::of(
            sql: sprintf(
                $template,
                $this->column->column(),
                $this->direction->seekOperator(),
                $placeholder->boundTo(column: $this->column)
            ),
            parameters: [$placeholder->name => $this->value]
        );
    }

    public function beyond(Placeholder $placeholder): Fragment
    {
        $comesFirst = $this->nullOrder->comesFirst(direction: $this->direction);

        if (is_null($this->value)) {
            $template = $comesFirst ? '%s IS NOT NULL' : '';

            return Fragment::of(sql: sprintf($template, $this->column->column()), parameters: []);
        }

        $template = $comesFirst ? '%1$s %2$s %3$s' : '(%1$s %2$s %3$s OR %1$s IS NULL)';

        return Fragment::of(
            sql: sprintf(
                $template,
                $this->column->column(),
                $this->direction->seekOperator(),
                $placeholder->boundTo(column: $this->column)
            ),
            parameters: [$placeholder->name => $this->value]
        );
    }
}
