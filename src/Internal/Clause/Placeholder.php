<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\FilterColumn;

final readonly class Placeholder
{
    private function __construct(public string $name)
    {
    }

    public static function seek(int $position): Placeholder
    {
        $template = 'seek_%d';

        return new Placeholder(name: sprintf($template, $position));
    }

    public static function start(): Placeholder
    {
        return new Placeholder(name: 'seek_start');
    }

    public static function filter(int $position): Placeholder
    {
        $template = 'filter_%d';

        return new Placeholder(name: sprintf($template, $position));
    }

    public function boundTo(FilterColumn $column): string
    {
        $template = ':%s';
        $bindingTemplate = $column->binding();

        return sprintf($bindingTemplate, sprintf($template, $this->name));
    }
}
