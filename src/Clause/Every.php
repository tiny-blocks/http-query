<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Clause;

use TinyBlocks\HttpQuery\Internal\Clause\Fragments;
use TinyBlocks\HttpQuery\LogicalOperator;

/**
 * Conjunction of SQL clauses, joining the non-empty ones with AND.
 *
 * <p>Every placeholder of the conjunction is unique. When a clause binds a name an earlier clause already
 * bound, the name is replaced by a free one in the SQL and in the parameters of the later clause, so each
 * clause keeps its own value whatever the order.</p>
 */
final readonly class Every implements SqlClause
{
    private function __construct(private string $sql, private array $parameters)
    {
    }

    /**
     * Combines the given clauses into a conjunction.
     *
     * @param SqlClause ...$clauses The clauses combined with AND.
     * @return Every The conjunction of the clauses.
     */
    public static function of(SqlClause ...$clauses): Every
    {
        $fragments = array_map(
            static fn(SqlClause $clause): Fragment => Fragment::of(
                sql: $clause->isEmpty() ? '' : $clause->sql(),
                parameters: $clause->parameters()
            ),
            $clauses
        );
        $fragment = Fragments::createFrom(elements: $fragments)->joinedBy(operator: LogicalOperator::AND);

        return new Every(sql: $fragment->sql(), parameters: $fragment->parameters());
    }

    public function sql(): string
    {
        return $this->sql;
    }

    public function isEmpty(): bool
    {
        return $this->sql === '';
    }

    /**
     * Returns the conjunction as a WHERE, ready for a statement that may have no condition.
     *
     * @return string The conjunction after the WHERE keyword, or an empty text when no clause has SQL.
     */
    public function toWhere(): string
    {
        $template = $this->isEmpty() ? '%s' : 'WHERE %s';

        return sprintf($template, $this->sql);
    }

    /**
     * Returns the values bound to the conjunction placeholders.
     *
     * @return array<string, mixed> The values bound to the conjunction placeholders.
     */
    public function parameters(): array
    {
        return $this->parameters;
    }
}
