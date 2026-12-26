<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortFieldLimitIsNegative;
use TinyBlocks\HttpQuery\Exceptions\SortFieldNotAllowed;
use TinyBlocks\HttpQuery\Sort;

final readonly class SortableFields
{
    private function __construct(private array $fields, private int $maximum)
    {
        if ($maximum < 0) {
            throw SortFieldLimitIsNegative::from(maximum: $maximum);
        }
    }

    public static function from(array $fields, int $maximum): SortableFields
    {
        return new SortableFields(fields: $fields, maximum: $maximum);
    }

    public function permit(Sort $sort, TieBreaker $tieBreaker): Sort
    {
        $requested = $sort->fields();
        $count = count($requested);

        if ($count > $this->maximum) {
            throw SortExpressionIsInvalid::tooManyFields(count: $count, maximum: $this->maximum);
        }

        $unknown = array_find(
            $requested,
            fn(string $field): bool => !in_array($field, $this->fields, true) && !$tieBreaker->matches(field: $field)
        );

        if (!is_null($unknown)) {
            throw SortFieldNotAllowed::from(field: $unknown);
        }

        $repeated = array_find(
            $requested,
            static fn(string $field, int $position): bool => array_search($field, $requested, true) !== $position
        );

        if (!is_null($repeated)) {
            throw SortExpressionIsInvalid::fieldRepeated(field: $repeated);
        }

        return $sort;
    }

    public function withFields(array $fields): SortableFields
    {
        return new SortableFields(fields: $fields, maximum: $this->maximum);
    }

    public function withMaximum(int $maximum): SortableFields
    {
        return new SortableFields(fields: $this->fields, maximum: $maximum);
    }
}
