<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Collection\Collection;

/**
 * @template TValue
 */
final readonly class Window
{
    /**
     * @param Collection<TValue> $items
     */
    private function __construct(private Collection $items, private bool $hasNext)
    {
    }

    /**
     * @template TElement
     * @param iterable<TElement> $items
     * @return Window<TElement>
     */
    public static function from(iterable $items, int $limit): Window
    {
        $elements = iterator_to_array($items, false);

        /** @var Collection<TElement> $trimmed */
        $trimmed = Collection::createFrom(elements: array_slice($elements, 0, $limit));

        return new Window(items: $trimmed, hasNext: count($elements) > $limit);
    }

    /**
     * @return Collection<TValue>
     */
    public function items(): Collection
    {
        return $this->items;
    }

    public function hasNext(): bool
    {
        return $this->hasNext;
    }
}
