<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Rsql;

use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Group;

final readonly class RenderedGroup
{
    private function __construct(private Group $group)
    {
    }

    public static function from(Group $group): RenderedGroup
    {
        return new RenderedGroup(group: $group);
    }

    public function toString(): string
    {
        $operator = $this->group->operator();
        $children = array_map(
            static fn(Filter $filter): string => Expression::from(filter: $filter)->nestedWithin(parent: $operator),
            $this->group->filters()
        );

        return implode($operator->value, array_diff($children, ['']));
    }
}
