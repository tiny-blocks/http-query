<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery;

/**
 * Logical connective of a FIQL/RSQL group, backed by its canonical token.
 *
 * <p>The AND token (<code>;</code>) binds tighter than the OR token (<code>,</code>). A filter may also
 * write them as the words <code>and</code> and <code>or</code>, in lowercase, with a space on each side.</p>
 *
 * @see https://github.com/jirutka/rsql-parser
 */
enum LogicalOperator: string
{
    case OR = ',';
    case AND = ';';

    /**
     * Returns the SQL keyword joining the children of a group under this connective.
     *
     * @return string AND for the AND connective, OR for the OR connective.
     */
    public function sqlKeyword(): string
    {
        return match ($this) {
            LogicalOperator::OR  => 'OR',
            LogicalOperator::AND => 'AND'
        };
    }

    /**
     * Tells whether a group under this connective holds only when all of its children hold.
     *
     * @return bool True for the AND connective.
     */
    public function isConjunction(): bool
    {
        return $this === LogicalOperator::AND;
    }

    /**
     * Tells whether this connective binds tighter than the given one.
     *
     * @param LogicalOperator $other The connective to compare against.
     * @return bool True when this connective binds tighter.
     */
    public function bindsTighterThan(LogicalOperator $other): bool
    {
        return $this === LogicalOperator::AND && $other === LogicalOperator::OR;
    }
}
