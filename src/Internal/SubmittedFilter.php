<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\FilterExpressionIsInvalid;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Internal\Rsql\FilterSequence;
use TinyBlocks\HttpQuery\Internal\Rsql\Scanner;

final readonly class SubmittedFilter
{
    private const string TEXT = '/^[^\x00]*+$/Du';

    private function __construct(private RawParameter $parameter)
    {
    }

    public static function from(RawParameter $parameter): SubmittedFilter
    {
        return new SubmittedFilter(parameter: $parameter);
    }

    public function toFilter(): Filter
    {
        if ($this->parameter->isAbsent()) {
            return Group::none();
        }

        $expression = $this->parameter->toString();

        if (preg_match(self::TEXT, $expression) !== 1) {
            throw FilterExpressionIsInvalid::from(expression: $expression);
        }

        $scanner = Scanner::from(input: $expression);
        $filter = FilterSequence::disjunction()->read(depth: 0, scanner: $scanner);

        return $scanner->isAtEnd() ? $filter : throw $scanner->failure();
    }
}
