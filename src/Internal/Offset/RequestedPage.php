<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Offset;

use TinyBlocks\HttpQuery\Exceptions\PageNumberOutOfRange;
use TinyBlocks\HttpQuery\Offset\Pagination;

final readonly class RequestedPage
{
    private function __construct(private int $page, private int $perPage)
    {
    }

    public static function from(int $page, int $perPage): RequestedPage
    {
        return new RequestedPage(page: $page, perPage: $perPage);
    }

    public function toPagination(): Pagination
    {
        try {
            return Pagination::fromPage(page: $this->page, perPage: $this->perPage);
        } catch (PageNumberOutOfRange $failure) {
            throw $failure->causedByRequest();
        }
    }
}
