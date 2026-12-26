<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Http\Attribute;

final readonly class RawParameter
{
    private function __construct(private Attribute $attribute)
    {
    }

    public static function from(Attribute $attribute): RawParameter
    {
        return new RawParameter(attribute: $attribute);
    }

    public function isAbsent(): bool
    {
        return $this->toString() === '' && !$this->isNested();
    }

    public function isNested(): bool
    {
        return $this->attribute->toArray() !== [];
    }

    public function toString(): string
    {
        return $this->attribute->toString();
    }

    public function isInteger(): bool
    {
        return preg_match('/^-?\d++$/D', $this->toString()) === 1;
    }

    public function toInteger(): int
    {
        return (int)$this->toString();
    }
}
