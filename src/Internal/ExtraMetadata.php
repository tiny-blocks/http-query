<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

final readonly class ExtraMetadata
{
    private function __construct(private array $entries)
    {
    }

    public static function none(): ExtraMetadata
    {
        return new ExtraMetadata(entries: []);
    }

    public function with(array $entries): ExtraMetadata
    {
        return new ExtraMetadata(entries: array_replace($this->entries, $entries));
    }

    public function after(array $pagination): array
    {
        return ($pagination + $this->entries);
    }
}
