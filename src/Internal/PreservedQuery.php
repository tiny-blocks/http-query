<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\PreservedParameterIsInvalid;

final readonly class PreservedQuery
{
    private function __construct(private array $parameters)
    {
    }

    public static function from(array $parameters): PreservedQuery
    {
        foreach ($parameters as $name => $value) {
            $parameterName = ParameterName::from(value: (string)$name);
            $leaves = [$value];

            array_walk_recursive($leaves, static function (mixed $leaf) use ($parameterName): void {
                if (!is_string($leaf)) {
                    throw PreservedParameterIsInvalid::fromValue(name: $parameterName->value);
                }
            });
        }

        return new PreservedQuery(parameters: $parameters);
    }

    public function toString(): string
    {
        return http_build_query($this->parameters, '', '&', PHP_QUERY_RFC3986);
    }
}
