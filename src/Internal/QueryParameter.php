<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

final readonly class QueryParameter
{
    private const array READABLE = ['%21' => '!', '%28' => '(', '%29' => ')', '%3D' => '='];

    private function __construct(private string $name, private string $value)
    {
    }

    public static function from(string $name, string $value): QueryParameter
    {
        return new QueryParameter(name: $name, value: $value);
    }

    public function toString(): string
    {
        if ($this->value === '') {
            return '';
        }

        $template = '%s=%s';

        return sprintf($template, $this->name, strtr(rawurlencode($this->value), self::READABLE));
    }
}
