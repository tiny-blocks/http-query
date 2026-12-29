<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

enum PagePosition: string
{
    case CURSOR = 'cursor';
    case NUMBER = 'number';
}
