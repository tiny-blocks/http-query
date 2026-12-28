<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Exceptions\FilterExpressionIsInvalid;
use TinyBlocks\HttpQuery\Filter;

/**
 * Production of the RSQL grammar that reads one node of the filter tree.
 */
interface FilterTerm
{
    /**
     * Reads the node at the position of the scanner, leaving the scanner after it.
     *
     * @param int $depth The number of parentheses open around the node.
     * @param Scanner $scanner The scanner of the expression.
     * @return Filter The node read from the expression.
     * @throws FilterExpressionIsInvalid If the expression has no such node at that position.
     */
    public function read(int $depth, Scanner $scanner): Filter;
}
