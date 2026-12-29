<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Clause;

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\FilterColumnNotMapped;
use TinyBlocks\HttpQuery\Exceptions\FilterValueCountIsInvalid;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Internal\FilterRenderer;
use TinyBlocks\HttpQuery\LogicalOperator;

/**
 * Predicate assembled from comparisons mapped onto their columns.
 */
final readonly class Filters implements SqlClause
{
    private function __construct(private string $sql, private array $parameters)
    {
    }

    /**
     * Assembles the conjunction predicate from the columns and a flat list of comparisons.
     *
     * <p>Each comparison is rendered by the first custom renderer that supports its operator, or by
     * the built-in rendering when none does, and the comparisons are joined with AND.</p>
     *
     * @param FilterColumns $columns The column each filterable field maps to.
     * @param list<Comparison> $comparisons The comparisons to render against the columns.
     * @param OperatorRenderer ...$renderers The custom renderers consulted before the built-in rendering.
     * @return Filters The predicate joining every comparison with AND.
     * @throws FilterColumnNotMapped When a comparison targets a field absent from the columns.
     * @throws FilterValueCountIsInvalid When a comparison other than IN and NOT_IN does not have one value.
     */
    public static function from(FilterColumns $columns, array $comparisons, OperatorRenderer ...$renderers): Filters
    {
        $fragment = FilterRenderer::from($columns, ...$renderers)
            ->fragments(offset: 0, filters: $comparisons)
            ->joinedBy(operator: LogicalOperator::AND);

        return new Filters(sql: $fragment->sql(), parameters: $fragment->parameters());
    }

    /**
     * Assembles the predicate from the columns and the full filter tree, honoring every connective.
     *
     * <p>A group renders its non-empty children joined by its own connective and wrapped in
     * parentheses, so an OR group and a nested group survive end-to-end. An empty tree renders an
     * empty predicate.</p>
     *
     * @param Filter $filter The full filter tree to render.
     * @param FilterColumns $columns The column each filterable field maps to.
     * @param OperatorRenderer ...$renderers The custom renderers consulted before the built-in rendering.
     * @return Filters The predicate rendered from the tree.
     * @throws FilterColumnNotMapped When a comparison targets a field absent from the columns.
     * @throws FilterValueCountIsInvalid When a comparison other than IN and NOT_IN does not have one value.
     */
    public static function fromTree(Filter $filter, FilterColumns $columns, OperatorRenderer ...$renderers): Filters
    {
        $fragment = FilterRenderer::from($columns, ...$renderers)->render(filter: $filter, offset: 0);

        return new Filters(sql: $fragment->sql(), parameters: $fragment->parameters());
    }

    /**
     * Returns the rendered predicate.
     *
     * @return string The rendered predicate.
     */
    public function sql(): string
    {
        return $this->sql;
    }

    public function isEmpty(): bool
    {
        return $this->sql === '';
    }

    /**
     * Returns the values bound to the predicate placeholders.
     *
     * @return array<string, mixed> The values bound to the predicate placeholders.
     */
    public function parameters(): array
    {
        return $this->parameters;
    }
}
