<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\PreservedParameterIsInvalid;
use TinyBlocks\HttpQuery\PreservedParameters;

final readonly class PreservedNames
{
    private function __construct(private array $names)
    {
    }

    public static function from(string ...$names): PreservedNames
    {
        $declared = array_map(static fn(string $name): string => ParameterName::from(value: $name)->value, $names);

        return new PreservedNames(names: array_flip($declared));
    }

    public function presentIn(array $parameters): PreservedParameters
    {
        try {
            return PreservedParameters::from(parameters: array_intersect_key($parameters, $this->names));
        } catch (PreservedParameterIsInvalid $failure) {
            throw $failure->causedByRequest();
        }
    }
}
