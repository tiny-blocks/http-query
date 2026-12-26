<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\Fragment;

final class Placeholders
{
    private array $taken = [];

    private function __construct()
    {
    }

    public static function none(): Placeholders
    {
        return new Placeholders();
    }

    public function claim(Fragment $fragment): Fragment
    {
        $names = [];

        foreach (array_filter(array_keys($fragment->parameters()), is_string(...)) as $key) {
            $name = ltrim($key, ':');
            $names[$name] = $name;
        }

        $repeated = array_intersect_key($names, $this->taken);
        $this->taken += $names;

        if ($repeated === []) {
            return $fragment;
        }

        $renaming = PlaceholderRenaming::from(taken: $this->taken, repeated: $repeated);
        $this->taken += $renaming->freeNames();

        return $renaming->applyTo(fragment: $fragment);
    }
}
