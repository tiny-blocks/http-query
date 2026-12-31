<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Collection\Collection;

final readonly class Window
{
    private function __construct(private Collection $items, private bool $hasNext)
    {
    }

    public static function from(iterable $items, int $limit): Window
    {
        $elements = iterator_to_array($items, false);

        $trimmed = Collection::createFrom(elements: array_slice($elements, 0, $limit));

        return new Window(items: $trimmed, hasNext: count($elements) > $limit);
    }

    public function items(): Collection
    {
        return $this->items;
    }

    public function hasNext(): bool
    {
        return $this->hasNext;
    }
}
