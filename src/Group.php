<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery;

use TinyBlocks\HttpQuery\Internal\Rsql\RenderedGroup;

/**
 * Composite of the filter tree joining child filters under a single logical connective.
 */
final readonly class Group implements Filter
{
    private function __construct(private array $filters, private LogicalOperator $operator)
    {
    }

    /**
     * Creates a Group from its child filters and the logical connective joining them.
     *
     * @param list<Filter> $filters The child filters joined by the connective.
     * @param LogicalOperator $operator The logical connective joining the children.
     * @return Group The composed group.
     */
    public static function of(array $filters, LogicalOperator $operator): Group
    {
        return new Group(filters: $filters, operator: $operator);
    }

    /**
     * Creates an empty Group that carries no child filters.
     *
     * @return Group The empty group standing for the absence of a filter.
     */
    public static function none(): Group
    {
        return new Group(filters: [], operator: LogicalOperator::AND);
    }

    /**
     * Returns the child filters joined by the connective.
     *
     * @return list<Filter> The child filters.
     */
    public function filters(): array
    {
        return $this->filters;
    }

    public function isEmpty(): bool
    {
        return array_all($this->filters(), static fn(Filter $filter): bool => $filter->isEmpty());
    }

    /**
     * Returns the logical connective joining the child filters.
     *
     * @return LogicalOperator The logical connective.
     */
    public function operator(): LogicalOperator
    {
        return $this->operator;
    }

    /**
     * Returns the Group as the text of a filter.
     *
     * <p>Each comparison is written as {@see Comparison::toExpression()} writes it, and an OR inside an AND goes
     * between parentheses. A group without comparisons gives an empty text, which is no filter, so it selects every
     * row. The text still has to be encoded in the query string.</p>
     *
     * @return string The filter expression, empty when the group is empty.
     */
    public function toExpression(): string
    {
        return RenderedGroup::from(group: $this)->toString();
    }
}
