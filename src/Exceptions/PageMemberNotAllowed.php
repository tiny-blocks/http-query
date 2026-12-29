<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Code;

/**
 * Raised when a request carries a member of the page family that the endpoint does not read.
 *
 * An offset page reads page[size] and page[number], and a cursor page reads page[size] and page[cursor]. Any other
 * member, such as page[limit], is rejected instead of being ignored, since the client would receive another page
 * than the one it asked for. The message never carries the member of the request.
 */
final class PageMemberNotAllowed extends InvalidArgumentException implements HttpQueryException
{
    private const string REASON_TEMPLATE = 'Page accepts only page[size] and page[%s].';

    private function __construct(string $position)
    {
        $template = PageMemberNotAllowed::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $position), code: Code::BAD_REQUEST->value);
    }

    /**
     * Creates a PageMemberNotAllowed from the member that chooses the page of the endpoint.
     *
     * @param string $position The member that chooses the page, accepted beside the size.
     * @return PageMemberNotAllowed The composed exception naming the accepted members.
     */
    public static function from(string $position): PageMemberNotAllowed
    {
        return new PageMemberNotAllowed(position: $position);
    }
}
