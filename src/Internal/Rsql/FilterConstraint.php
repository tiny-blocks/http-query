<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Filter;

final readonly class FilterConstraint implements FilterTerm
{
    private const int MAX_DEPTH = 32;

    public function read(int $depth, Scanner $scanner): Filter
    {
        if (!$scanner->advances(character: '(')) {
            return new FilterComparison()->read(depth: $depth, scanner: $scanner);
        }

        if ($depth >= self::MAX_DEPTH) {
            throw $scanner->failure();
        }

        $filter = FilterSequence::disjunction()->read(depth: ($depth + 1), scanner: $scanner);

        return $scanner->advances(character: ')') ? $filter : throw $scanner->failure();
    }
}
