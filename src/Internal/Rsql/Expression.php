<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\LogicalOperator;

final readonly class Expression
{
    private function __construct(private string $value, private ?LogicalOperator $connective)
    {
    }

    public static function from(Filter $filter): Expression
    {
        return match (true) {
            $filter instanceof Group      => new Expression(
                value: RenderedGroup::from(group: $filter)->toString(),
                connective: $filter->operator()
            ),
            $filter instanceof Comparison => new Expression(
                value: RenderedComparison::from(comparison: $filter)->toString(),
                connective: null
            )
        };
    }

    public function value(): string
    {
        return $this->value;
    }

    public function nestedWithin(LogicalOperator $parent): string
    {
        if ($this->value === '' || is_null($this->connective) || !$parent->bindsTighterThan(other: $this->connective)) {
            return $this->value;
        }

        $template = '(%s)';

        return sprintf($template, $this->value);
    }
}
