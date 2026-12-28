<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;

final readonly class PageSizes
{
    private const int UNDECLARED_DEFAULT = 20;

    private function __construct(private ?int $default, private int $maximum)
    {
        if ($maximum < 1) {
            throw PageSizeOutOfRange::belowMinimum(perPage: $maximum);
        }

        $declared = ($default ?? 1);

        if ($declared < 1) {
            throw PageSizeOutOfRange::belowMinimum(perPage: $declared);
        }

        if ($declared > $maximum) {
            throw PageSizeOutOfRange::aboveMaximum(maximum: $maximum, perPage: $declared);
        }
    }

    public static function upTo(int $maximum): PageSizes
    {
        return new PageSizes(default: null, maximum: $maximum);
    }

    public function sizeFor(?int $requested): int
    {
        if (is_null($requested)) {
            return ($this->default ?? min(self::UNDECLARED_DEFAULT, $this->maximum));
        }

        try {
            $this->withDefault(default: $requested);
        } catch (PageSizeOutOfRange $failure) {
            throw $failure->causedByRequest();
        }

        return $requested;
    }

    public function withDefault(int $default): PageSizes
    {
        return new PageSizes(default: $default, maximum: $this->maximum);
    }

    public function withMaximum(int $maximum): PageSizes
    {
        return new PageSizes(default: $this->default, maximum: $maximum);
    }
}
