<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Collection\Collection;

final readonly class RenderedRows
{
    private function __construct(private Collection $items)
    {
    }

    public static function from(Collection $items): RenderedRows
    {
        return new RenderedRows(items: $items);
    }

    public function toArray(): array
    {
        $rows = $this->items->elements();

        return is_null(NestedValues::from(values: $rows)->firstObject()) ? $rows : $this->items->toArray();
    }
}
