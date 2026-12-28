<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Internal\Rsql\Expression;
use TinyBlocks\HttpQuery\Pagination;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Sort;

final readonly class ResultUri
{
    private function __construct(private BaseUri $base, private string $repeated)
    {
    }

    public static function from(Sort $sort, Filter $filter, string $baseUri, PreservedParameters $preserved): ResultUri
    {
        $base = BaseUri::from(uri: $baseUri);
        $preservedQuery = $preserved->toQueryString();
        $repeated = [
            $base->queryBeside(preserved: $preservedQuery),
            QueryParameter::from(name: 'filter', value: Expression::from(filter: $filter)->value())->toString(),
            QueryParameter::from(name: 'sort', value: $sort->toExpression())->toString(),
            $preservedQuery
        ];

        return new ResultUri(base: $base, repeated: implode('&', [...array_diff($repeated, ['']), '']));
    }

    public function at(Pagination $pagination): string
    {
        $template = '%s%s';

        return $this->base->withQuery(query: sprintf($template, $this->repeated, $pagination->toQueryString()));
    }
}
