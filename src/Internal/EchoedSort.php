<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Sort;

enum EchoedSort: string
{
    case COMPLETED = 'completed';
    case SUBMITTED = 'submitted';

    public function sortFor(Sort $sort, TieBreaker $tieBreaker): Sort
    {
        return match ($this) {
            EchoedSort::COMPLETED => $sort->isEmpty() ? $sort : $tieBreaker->complete(sort: $sort),
            EchoedSort::SUBMITTED => $sort
        };
    }
}
