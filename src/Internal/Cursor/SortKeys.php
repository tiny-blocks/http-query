<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use Closure;
use TinyBlocks\HttpQuery\Exceptions\CursorKeyIsMissing;
use TinyBlocks\HttpQuery\Sort;

final class SortKeys
{
    private function __construct()
    {
    }

    public static function from(Sort $sort): Closure
    {
        $fields = $sort->fields();

        return static fn(array $row): array => array_map(
            static fn(string $field): mixed => array_key_exists($field, $row)
                ? $row[$field]
                : throw CursorKeyIsMissing::from(field: $field),
            $fields
        );
    }
}
