<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Models;

use TinyBlocks\HttpQuery\Clause\SqlClause;

final readonly class ConstantSqlClause implements SqlClause
{
    private function __construct(private string $sql, private array $parameters)
    {
    }

    public static function from(string $sql, array $parameters): ConstantSqlClause
    {
        return new ConstantSqlClause(sql: $sql, parameters: $parameters);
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
