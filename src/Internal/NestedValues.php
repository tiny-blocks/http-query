<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use function is_array;
use function is_object;

final readonly class NestedValues
{
    private function __construct(private array $values)
    {
    }

    public static function from(array $values): NestedValues
    {
        return new NestedValues(values: $values);
    }

    public function firstObject(): ?object
    {
        foreach ($this->values as $value) {
            $found = is_array($value) ? NestedValues::from(values: $value)->firstObject() : $value;

            if (is_object($found)) {
                return $found;
            }
        }

        return null;
    }
}
