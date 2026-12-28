<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Collection\Collection;

/**
 * @template TValue
 */
final readonly class RenderedRows
{
    /**
     * @param Collection<TValue> $items
     */
    private function __construct(private Collection $items)
    {
    }

    /**
     * @template TElement
     * @param Collection<TElement> $items
     * @return RenderedRows<TElement>
     */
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
