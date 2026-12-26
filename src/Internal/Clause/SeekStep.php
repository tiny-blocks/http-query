<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Clause;

use TinyBlocks\HttpQuery\Clause\Fragment;

final readonly class SeekStep
{
    private function __construct(private Fragment $tie, private Fragment $reach, private Fragment $beyond)
    {
    }

    public static function from(Fragment $tie, Fragment $reach, Fragment $beyond): SeekStep
    {
        return new SeekStep(tie: $tie, reach: $reach, beyond: $beyond);
    }

    public function followedBy(Fragment $later): Fragment
    {
        if ($later->sql() === '') {
            return $this->beyond;
        }

        $template = $this->beyond->sql() === '' ? '%s(%s AND %s)' : '(%s OR (%s AND %s))';

        $sql = sprintf($template, $this->beyond->sql(), $this->tie->sql(), $later->sql());
        $parameters = [...$this->beyond->parameters(), ...$this->tie->parameters(), ...$later->parameters()];

        if ($this->reach->sql() === '') {
            return Fragment::of(sql: $sql, parameters: $parameters);
        }

        $template = '(%s AND %s)';

        return Fragment::of(
            sql: sprintf($template, $this->reach->sql(), $sql),
            parameters: [...$this->reach->parameters(), ...$parameters]
        );
    }
}
