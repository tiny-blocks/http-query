<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Comparison;

final readonly class RenderedComparison
{
    private const string RESERVED = " \t\n\v\f\r\"'();,=!~<>";

    private function __construct(private Comparison $comparison)
    {
    }

    public static function from(Comparison $comparison): RenderedComparison
    {
        return new RenderedComparison(comparison: $comparison);
    }

    public function toString(): string
    {
        $template = '"%s"';
        $arguments = array_map(
            static fn(string $value): string => $value !== '' && strcspn($value, self::RESERVED) === strlen($value)
                ? $value
                : sprintf($template, addcslashes($value, '"\\')),
            $this->comparison->values()
        );

        $operator = $this->comparison->operator();
        $template = $operator->isMultiValued() ? '%s%s(%s)' : '%s%s%s';

        return sprintf($template, $this->comparison->field(), $operator->value, implode(',', $arguments));
    }
}
