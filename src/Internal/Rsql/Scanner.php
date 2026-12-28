<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Exceptions\FilterExpressionIsInvalid;
use TinyBlocks\HttpQuery\LogicalOperator;
use TinyBlocks\HttpQuery\Operator;

final class Scanner
{
    private const array SIGNS = [
        '<'  => Operator::LESS_THAN->value,
        '>'  => Operator::GREATER_THAN->value,
        '<=' => Operator::LESS_THAN_OR_EQUAL->value,
        '>=' => Operator::GREATER_THAN_OR_EQUAL->value
    ];
    private const array WORDS = [LogicalOperator::OR->value => ' or ', LogicalOperator::AND->value => ' and '];
    private const string BLANKS = " \t";
    private const string QUOTED = '/\G(?|"((?:[^"\\\\]++|\\\\.)*+)"|\'((?:[^\'\\\\]++|\\\\.)*+)\')/s';
    private const string ESCAPED = '/\\\\(.)/s';
    private const string RESERVED = ' "\'();,=!~<>';

    private int $position = 0;

    private function __construct(private readonly string $input)
    {
    }

    public static function from(string $input): Scanner
    {
        return new Scanner(input: $input);
    }

    public function joins(LogicalOperator $connective): bool
    {
        if ($this->advances(character: $connective->value)) {
            return true;
        }

        $word = self::WORDS[$connective->value];
        $start = ($this->position + strspn($this->input, self::BLANKS, $this->position) - 1);

        if (substr($this->input, $start, strlen($word)) !== $word) {
            return false;
        }

        $this->position = ($start + strlen($word));

        return true;
    }

    public function value(): string
    {
        if (!$this->advances(character: '"') && !$this->advances(character: "'")) {
            return $this->unreserved();
        }

        $start = ($this->position - 1);

        if (preg_match(self::QUOTED, $this->input, $quoted, 0, $start) !== 1) {
            throw $this->failure();
        }

        $this->position = ($start + strlen($quoted[0]));

        return (string)preg_replace(self::ESCAPED, '$1', $quoted[1]);
    }

    public function failure(): FilterExpressionIsInvalid
    {
        return FilterExpressionIsInvalid::from(expression: $this->input);
    }

    public function isAtEnd(): bool
    {
        return trim(substr($this->input, $this->position), self::BLANKS) === '';
    }

    public function advances(string $character): bool
    {
        $next = ($this->position + strspn($this->input, self::BLANKS, $this->position));

        if (($this->input[$next] ?? '') !== $character) {
            return false;
        }

        $this->position = ($next + 1);

        return true;
    }

    public function operator(): Operator
    {
        $start = ($this->position + strspn($this->input, self::BLANKS, $this->position));
        $width = str_contains('<>', ($this->input[$start] ?? '='))
            ? strspn($this->input, '<>=', $start)
            : (2 + strcspn($this->input, '=', ($start + 1)));
        $token = substr($this->input, $start, $width);
        $this->position = ($start + $width);

        return (Operator::tryFrom((self::SIGNS[$token] ?? $token)) ?? throw $this->failure());
    }

    public function unreserved(): string
    {
        $start = ($this->position + strspn($this->input, ' ', $this->position));
        $width = strcspn($this->input, self::RESERVED, $start);
        $this->position = ($start + $width);

        return $width === 0 ? throw $this->failure() : substr($this->input, $start, $width);
    }
}
