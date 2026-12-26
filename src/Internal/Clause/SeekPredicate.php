<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Cursor\Keyset;

final readonly class SeekPredicate
{
    private const string NOTHING_BEYOND = '1 = 0';

    private function __construct(
        private Keyset $keyset,
        private FilterColumns $columns,
        private NullOrder $nullOrder
    ) {
    }

    public static function from(Keyset $keyset, FilterColumns $columns, NullOrder $nullOrder): SeekPredicate
    {
        return new SeekPredicate(keyset: $keyset, columns: $columns, nullOrder: $nullOrder);
    }

    public function toFragment(): Fragment
    {
        $nothing = Fragment::of(sql: '', parameters: []);

        if (!$this->keyset->hasCursor()) {
            return $nothing;
        }

        $cursor = $this->keyset->cursor();
        $predicate = $nothing;

        foreach (array_reverse($this->keyset->orders(), true) as $position => $order) {
            $key = SeekKey::from(
                value: $cursor[$order->field()],
                column: $this->columns->for(field: $order->field()),
                direction: $order->direction(),
                nullOrder: $this->nullOrder
            );
            $predicate = SeekStep::from(
                tie: $key->tie(placeholder: Placeholder::seek(position: ($position * 2 + 1))),
                reach: $position === 0 ? $key->reach(placeholder: Placeholder::start()) : $nothing,
                beyond: $key->beyond(placeholder: Placeholder::seek(position: ($position * 2)))
            )->followedBy(later: $predicate);
        }

        return $predicate->sql() === '' ? Fragment::of(sql: self::NOTHING_BEYOND, parameters: []) : $predicate;
    }
}
