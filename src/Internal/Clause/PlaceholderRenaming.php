<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\Fragment;

final readonly class PlaceholderRenaming
{
    private const string PLACEHOLDER = '/(?<!:):(?<name>\w+)/';

    private function __construct(private array $freeNames)
    {
    }

    public static function from(array $taken, array $repeated): PlaceholderRenaming
    {
        $template = '%s_%d';
        $freeNames = [];

        foreach ($repeated as $name) {
            $suffix = 1;

            while (isset($taken[sprintf($template, $name, $suffix)])) {
                $suffix++;
            }

            $freeNames[$name] = sprintf($template, $name, $suffix);
        }

        return new PlaceholderRenaming(freeNames: $freeNames);
    }

    public function applyTo(Fragment $fragment): Fragment
    {
        $parameters = [];

        foreach ($fragment->parameters() as $key => $boundValue) {
            $name = ltrim($key, ':');
            $parameters[($this->freeNames[$name] ?? $name)] = $boundValue;
        }

        $template = ':%s';
        $sql = preg_replace_callback(
            PlaceholderRenaming::PLACEHOLDER,
            fn(array $placeholder): string => sprintf(
                $template,
                ($this->freeNames[$placeholder['name']] ?? $placeholder['name'])
            ),
            $fragment->sql()
        );

        return Fragment::of(sql: (string)$sql, parameters: $parameters);
    }

    public function freeNames(): array
    {
        return array_combine($this->freeNames, $this->freeNames);
    }
}
