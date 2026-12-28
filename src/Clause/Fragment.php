<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Clause;

/**
 * SQL fragment with its bound parameters: a condition of your own, or the one that a custom operator renders.
 *
 * <p>Put a top-level <code>OR</code> in parentheses before the fragment is combined with other clauses.</p>
 */
final readonly class Fragment implements SqlClause
{
    private function __construct(private string $sql, private array $parameters)
    {
    }

    /**
     * Creates a Fragment from its rendered SQL and its bound parameters.
     *
     * @param string $sql The rendered fragment.
     * @param array<string, mixed> $parameters The values bound to the fragment placeholders.
     * @return Fragment The rendered fragment.
     */
    public static function of(string $sql, array $parameters): Fragment
    {
        return new Fragment(sql: $sql, parameters: $parameters);
    }

    public function sql(): string
    {
        return $this->sql;
    }

    public function isEmpty(): bool
    {
        return $this->sql === '';
    }

    public function parameters(): array
    {
        return $this->parameters;
    }
}
