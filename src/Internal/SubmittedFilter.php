<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Internal\Rsql\FilterParser;

final readonly class SubmittedFilter
{
    private function __construct(private RawParameter $parameter)
    {
    }

    public static function from(RawParameter $parameter): SubmittedFilter
    {
        return new SubmittedFilter(parameter: $parameter);
    }

    public function toFilter(): Filter
    {
        return $this->parameter->isAbsent()
            ? Group::none()
            : FilterParser::from(input: $this->parameter->toString())->parse();
    }
}
