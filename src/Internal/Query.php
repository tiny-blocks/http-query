<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Server\Decoded\QueryParameters;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

final readonly class Query
{
    private function __construct(
        private PageParameters $page,
        private Sort $sort,
        private Filter $filter,
        private int $pageSize,
        private PreservedParameters $preserved,
        private array $comparisons,
        private Sort $submittedSort
    ) {
    }

    public static function from(Schema $schema, ServerRequestInterface $request, PagePosition $position): Query
    {
        $parameters = QueryParameters::from(request: $request);
        $page = PageParameters::from(page: $parameters->get(key: 'page'), position: $position);
        $expression = RawParameter::from(attribute: $parameters->get(key: 'filter'));
        $filter = SubmittedFilter::from(parameter: $expression)->toFilter();
        $submittedSort = SubmittedSort::from(
            parameter: RawParameter::from(attribute: $parameters->get(key: 'sort'))
        )->toSort();

        return new Query(
            page: $page,
            sort: $schema->sortFor(sort: $submittedSort),
            filter: $filter,
            pageSize: $schema->pageSizeFor(requested: $page->size()),
            preserved: $schema->preservedFor(parameters: $parameters->toArray()),
            comparisons: $schema->comparisonsFor(filter: $filter, expression: $expression->toString()),
            submittedSort: $schema->echoedSortFor(sort: $submittedSort)
        );
    }

    public function sort(): Sort
    {
        return $this->sort;
    }

    public function filter(): Filter
    {
        return $this->filter;
    }

    public function pageSize(): int
    {
        return $this->pageSize;
    }

    public function preserved(): PreservedParameters
    {
        return $this->preserved;
    }

    public function pageNumber(): int
    {
        return $this->page->number();
    }

    public function comparisons(): array
    {
        return $this->comparisons;
    }

    public function cursorToken(): string
    {
        return $this->page->cursor();
    }

    public function submittedSort(): Sort
    {
        return $this->submittedSort;
    }
}
