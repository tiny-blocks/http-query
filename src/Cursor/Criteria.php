<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Cursor;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\FilterExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\FilterFieldNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\FilterOperatorNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\FilterShapeNotSupported;
use TinyBlocks\HttpQuery\Exceptions\FilterValueNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\PageMemberNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\PageParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PreservedParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortFieldNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\SortIsRequired;
use TinyBlocks\HttpQuery\Filter;
use TinyBlocks\HttpQuery\Internal\PagePosition;
use TinyBlocks\HttpQuery\Internal\Query;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

/**
 * Cursor (keyset) specification of a collection query, validated against the endpoint schema.
 *
 * <p>It parses the request query string and, against the schema, validates the filter into a
 * conjunction of comparisons and resolves the effective sort. It then produces the {@see Keyset}
 * view the consumer drives to fetch and render a forward-only cursor page. The pagination approach
 * is fixed, never inferred, so a cursor page always renders a cursor self link.</p>
 */
final readonly class Criteria
{
    private function __construct(
        private Sort $sort,
        private Filter $filter,
        private PreservedParameters $preserved,
        private Pagination $pagination,
        private array $comparisons,
        private Sort $submittedSort
    ) {
    }

    /**
     * Creates a Criteria from the schema and the request.
     *
     * <p>It parses the request query string and validates it against the schema, the incoming cursor
     * included: a token that cannot be decoded into one value per effective sort order, or whose
     * value breaks the kind the schema declares for its cursor key, is rejected here, and never
     * later while the seek is being built. The pagination always carries the incoming cursor token
     * and the page size.</p>
     *
     * @param Schema $schema The query contract the request is validated against.
     * @param ServerRequestInterface $request The incoming PSR-7 server request.
     * @return Criteria The criteria carrying the validated comparisons, the effective sort, and the pagination.
     * @throws FilterExpressionIsInvalid If the filter expression cannot be parsed.
     * @throws SortExpressionIsInvalid If the sort cannot be parsed, repeats a field, or carries too many fields.
     * @throws PageParameterIsInvalid If the page parameter is a plain value or a list, not the page family.
     * @throws PageMemberNotAllowed If the page has a member other than size and cursor.
     * @throws PageSizeOutOfRange If the page size is not an integer or falls outside the valid range.
     * @throws FilterShapeNotSupported If the filter is not a comparison or an AND group of comparisons.
     * @throws FilterFieldNotAllowed If a comparison targets a field that was never allowed.
     * @throws FilterOperatorNotAllowed If a comparison uses an operator not allowed for its field.
     * @throws FilterValueNotAllowed If a compared value falls outside the permitted set or kind.
     * @throws SortFieldNotAllowed If the sort orders by a field that was never declared sortable.
     * @throws PreservedParameterIsInvalid If a preserved parameter is neither a string nor nested strings.
     * @throws CursorIsInvalid If the cursor is not one value per sort order, breaks a kind, or is of another sort.
     */
    public static function fromQuery(Schema $schema, ServerRequestInterface $request): Criteria
    {
        $query = Query::from(schema: $schema, request: $request, position: PagePosition::CURSOR);
        $cursor = $schema->cursorFor(sort: $query->sort(), cursor: Token::from(token: $query->cursorToken()));

        return new Criteria(
            sort: $query->sort(),
            filter: $query->filter(),
            preserved: $query->preserved(),
            pagination: Pagination::from(cursor: $cursor, perPage: $query->pageSize()),
            comparisons: $query->comparisons(),
            submittedSort: $query->submittedSort()
        );
    }

    /**
     * Creates a Criteria from the request under the default schema.
     *
     * <p>The default schema is an empty contract: the default page-size bounds, no filterable or
     * sortable field, and no default sort. Any incoming filter or sort is then rejected, and the
     * pagination always carries the incoming cursor token and the page size.</p>
     *
     * <p>Without a sort there is nothing to anchor a page on, so {@see Criteria::keyset()} always raises
     * <code>SortIsRequired</code> for this criteria. Declare a tie-breaker and use {@see Criteria::fromQuery()} for
     * an endpoint with cursor pages.</p>
     *
     * @param ServerRequestInterface $request The incoming PSR-7 server request.
     * @return Criteria The criteria carrying the validated comparisons, the effective sort, and the pagination.
     * @throws FilterExpressionIsInvalid If the filter expression cannot be parsed.
     * @throws SortExpressionIsInvalid If the sort cannot be parsed, repeats a field, or carries too many fields.
     * @throws PageParameterIsInvalid If the page parameter is a plain value or a list, not the page family.
     * @throws PageMemberNotAllowed If the page has a member other than size and cursor.
     * @throws PageSizeOutOfRange If the page size is not an integer or falls outside the valid range.
     * @throws FilterShapeNotSupported If the filter is not a comparison or an AND group of comparisons.
     * @throws FilterFieldNotAllowed If a comparison targets a field that was never allowed.
     * @throws SortFieldNotAllowed If the sort orders by a field that was never declared sortable.
     * @throws CursorIsInvalid If a cursor is present, since the default schema has no sort to read it with.
     */
    public static function fromQueryWithDefaultSchema(ServerRequestInterface $request): Criteria
    {
        return Criteria::fromQuery(schema: Schema::default(), request: $request);
    }

    /**
     * Returns the effective sort.
     *
     * @return Sort The client sort when present, otherwise the schema default sort, completed by the tie-breaker.
     */
    public function sort(): Sort
    {
        return $this->sort;
    }

    /**
     * Returns the parsed filter tree.
     *
     * @return Filter The full filter tree, a comparison or a group of filters.
     */
    public function filter(): Filter
    {
        return $this->filter;
    }

    /**
     * Creates a Keyset cursor view ordered by the effective sort.
     *
     * <p>It pairs the effective sort with the validated filter and the cursor view. It works whether
     * an incoming cursor token is present, the first page yielding an empty cursor.</p>
     *
     * @return Keyset The cursor view carrying the seek inputs and the page builder.
     * @throws SortIsRequired If the effective sort is empty, so the keyset cannot anchor a page.
     */
    public function keyset(): Keyset
    {
        if ($this->sort->isEmpty()) {
            throw new SortIsRequired();
        }

        return Keyset::from(
            sort: $this->sort,
            filter: $this->filter,
            pagination: $this->pagination,
            submittedSort: $this->submittedSort,
            preserved: $this->preserved
        );
    }

    /**
     * Returns the validated conjunction of comparisons.
     *
     * @return list<Comparison> The validated comparisons, an empty list when there is no filter.
     */
    public function comparisons(): array
    {
        return $this->comparisons;
    }
}
