<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Code;

/**
 * Raised when a request carries the page parameter as a plain value or a list instead of the page family.
 *
 * The page is requested through page[size], page[number], and page[cursor]. A plain page=3 or a list page[]=3
 * names none of them, and is rejected instead of being ignored.
 */
final class PageParameterIsInvalid extends InvalidArgumentException implements HttpQueryException
{
    private const string REASON = 'Page must be given as page[size], page[number], or page[cursor].';

    public function __construct()
    {
        parent::__construct(message: PageParameterIsInvalid::REASON, code: Code::BAD_REQUEST->value);
    }
}
