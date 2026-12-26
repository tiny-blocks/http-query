<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery;

use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\FilterFieldNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\FilterOperatorNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\FilterShapeNotSupported;
use TinyBlocks\HttpQuery\Exceptions\FilterValueNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PreservedParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortExpressionIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\SortFieldLimitIsNegative;
use TinyBlocks\HttpQuery\Exceptions\SortFieldNotAllowed;
use TinyBlocks\HttpQuery\Internal\AllowedFilters;
use TinyBlocks\HttpQuery\Internal\Conjunction;
use TinyBlocks\HttpQuery\Internal\Cursor\CursorKeys;
use TinyBlocks\HttpQuery\Internal\ParameterName;
use TinyBlocks\HttpQuery\Internal\SortableFields;
use TinyBlocks\HttpQuery\Internal\TieBreaker;

/**
 * Declarative contract of the query an endpoint accepts, used to validate an incoming request.
 *
 * <p>It declares the filterable fields with their permitted operators, values, and kinds, the
 * client-sortable fields, the kind each cursor key value must match, the sort applied when the
 * client sends none, the unique field completing every effective sort and whether the navigation
 * links echo it, the page-size bounds, and the other query parameters every navigation URI preserves.
 * The query parameter names follow JSON:API and are fixed: <code>filter</code>, <code>sort</code>,
 * and the <code>page</code> family. The default page size is 20 and the maximum is 100. A client sort
 * carries at most 10 fields unless the schema replaces the maximum.</p>
 */
final readonly class Schema
{
    private function __construct(
        private AllowedFilters $allowed,
        private Sort $byDefault,
        private array $preserved,
        private CursorKeys $cursorKeys,
        private int $maxPerPage,
        private TieBreaker $tieBreaker,
        private int $defaultPerPage,
        private SortableFields $sortableFields,
        private bool $echoesTieBreaker,
        private bool $allowsDisjunction
    ) {
        if ($maxPerPage < 1) {
            throw PageSizeOutOfRange::belowMinimum(perPage: $maxPerPage);
        }

        if ($defaultPerPage < 1) {
            throw PageSizeOutOfRange::belowMinimum(perPage: $defaultPerPage);
        }

        if ($defaultPerPage > $maxPerPage) {
            throw PageSizeOutOfRange::aboveMaximum(maximum: $maxPerPage, perPage: $defaultPerPage);
        }
    }

    /**
     * Creates a Schema with an empty contract and the default page-size bounds.
     *
     * <p>The default page size is 20 and the maximum is 100. No field is filterable or sortable, and
     * there is no default sort.</p>
     *
     * @return Schema The empty schema with a default page size of 20 and a maximum of 100.
     */
    public static function create(): Schema
    {
        return Schema::default();
    }

    /**
     * Creates a Schema with an empty contract and the default page-size bounds.
     *
     * <p>The default page size is 20 and the maximum is 100. No field is filterable or sortable, and
     * there is no default sort.</p>
     *
     * @return Schema The default schema with a default page size of 20 and a maximum of 100.
     */
    public static function default(): Schema
    {
        return new Schema(
            allowed: AllowedFilters::createFromEmpty(),
            byDefault: Sort::fromExpression(expression: ''),
            preserved: [],
            cursorKeys: CursorKeys::createFromEmpty(),
            maxPerPage: 100,
            tieBreaker: TieBreaker::none(),
            defaultPerPage: 20,
            sortableFields: SortableFields::from(fields: [], maximum: 10),
            echoesTieBreaker: false,
            allowsDisjunction: false
        );
    }

    /**
     * Returns the effective sort, the configured default when the client omits one.
     *
     * <p>When the schema declares a tie-breaker, the effective sort is completed by it, so it always
     * ends in a unique field. The client may order by the tie-breaker field without it being declared
     * sortable. A client sort that orders by the same field twice, or by more fields than
     * <code>maxSortFields</code> allows, is rejected.</p>
     *
     * @param Sort $sort The incoming sort parsed from the request.
     * @return Sort The effective sort applied to the store.
     * @throws SortExpressionIsInvalid If the client sort repeats a field or carries too many fields.
     * @throws SortFieldNotAllowed If an order targets a field that is neither sortable nor the tie-breaker.
     */
    public function sortFor(Sort $sort): Sort
    {
        $permitted = $this->sortableFields->permit(sort: $sort, tieBreaker: $this->tieBreaker);

        return $this->tieBreaker->complete(sort: $permitted->isEmpty() ? $this->byDefault : $permitted);
    }

    /**
     * Returns a copy of the Schema declaring the fields the client may sort by.
     *
     * @param list<string> $fields The fields the client may sort by.
     * @return Schema A copy carrying the client-sortable fields.
     */
    public function sortable(array $fields): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields->withFields(fields: $fields),
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns the incoming cursor, validated against the effective sort and the declared cursor keys.
     *
     * <p>The cursor must decode into one value per effective sort order, and every value of a field
     * declared through <code>cursorKey</code> must match the declared kind. An absent cursor and a
     * null value carry no key, so they always pass. A field without a declared kind is not checked.</p>
     *
     * @param Sort $sort The effective sort the cursor values are keyed by.
     * @param Token $cursor The incoming cursor read from the request.
     * @return Token The incoming cursor, unchanged once validated.
     * @throws CursorIsInvalid If the cursor is not one value per sort order or breaks a cursor key kind.
     */
    public function cursorFor(Sort $sort, Token $cursor): Token
    {
        return $this->cursorKeys->permit(sort: $sort, cursor: $cursor);
    }

    /**
     * Returns a copy of the Schema declaring the kind every cursor value of the field must match.
     *
     * <p>A cursor token round-trips through the client, so its values are untrusted input. A cursor
     * whose value for the field does not match the kind is rejected while the request is parsed,
     * before the value reaches the store. The kind describes the value as the cursor carries it,
     * that is as it was read from the source rows.</p>
     *
     * @param string $field The ordering field whose cursor values are checked.
     * @param ValueKind $valueKind The kind every cursor value of the field must match.
     * @return Schema A copy carrying the original contract plus the cursor key kind.
     */
    public function cursorKey(string $field, ValueKind $valueKind): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys->with(kind: $valueKind, field: $field),
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema allowing the field under the operators, values, and kind.
     *
     * @param string $field The field the endpoint exposes for filtering.
     * @param list<Operator> $operators The operators permitted for the field.
     * @param ValueKind|null $valueKind The kind every value must match, or null to skip the kind check.
     * @param list<string>|null $allowedValues The permitted values, or null to permit any value.
     * @return Schema A copy carrying the original contract plus the allowed field.
     */
    public function filterable(
        string $field,
        array $operators,
        ?ValueKind $valueKind = null,
        ?array $allowedValues = null
    ): Schema {
        return new Schema(
            allowed: $this->allowed->with(
                kind: $valueKind,
                field: $field,
                values: $allowedValues,
                operators: $operators
            ),
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema with the maximum page size replaced.
     *
     * @param int $maxPerPage The maximum allowed page size.
     * @return Schema A copy of the schema carrying the new maximum page size.
     * @throws PageSizeOutOfRange If the maximum is below 1 or below the default page size.
     */
    public function maxPerPage(int $maxPerPage): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema declaring the query parameters every navigation URI preserves.
     *
     * <p>The parameters sit outside the filter, sort, and page families, a time window bounding the
     * collection for example. Each one the request carries is copied into the self link and into every
     * navigation link, so following a link keeps the window. A declared parameter the request omits is
     * left out. The declaration replaces any previous one.</p>
     *
     * @param list<string> $parameters The names of the query parameters every navigation URI preserves.
     * @return Schema A copy carrying the preserved parameter names.
     * @throws PreservedParameterIsInvalid If a name is empty, bracketed, or one of filter, sort, or page.
     */
    public function preserving(array $parameters): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: array_flip(array_map(
                static fn(string $name): string => ParameterName::from(value: $name)->value,
                $parameters
            )),
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema declaring the unique field that completes every effective sort.
     *
     * <p>A keyset page is deterministic only when the sort is a total order, which needs a unique field
     * as its last key. When the effective sort, the client sort or else the default sort, does not order
     * by the field, the field is appended in the direction of the last order. An effective sort that
     * already orders by the field is left unchanged, and an empty one becomes the field alone, ascending.
     * The client may order by the field without it being declared sortable. The submitted sort echoed in
     * the navigation links stays as the client sent it, unless <code>echoTieBreaker</code> is declared.</p>
     *
     * @param string $field The unique field that completes every effective sort.
     * @return Schema A copy carrying the tie-breaker field.
     * @throws SortExpressionIsInvalid If the field is empty, starts with a minus, or carries reserved characters.
     */
    public function tieBreaker(string $field): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: TieBreaker::from(field: $field),
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema with the sort applied when the client sends none.
     *
     * @param Sort $sort The sort applied when the client omits one.
     * @return Schema A copy carrying the default sort.
     */
    public function defaultSort(Sort $sort): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $sort,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns the requested page size, the default when none is requested, bounded by the maximum.
     *
     * @param int|null $requested The requested page size, or null when the query omits one.
     * @return int The effective page size within the maximum.
     * @throws PageSizeOutOfRange If the requested size is below 1 or exceeds the maximum.
     */
    public function pageSizeFor(?int $requested): int
    {
        $size = is_null($requested) ? $this->defaultPerPage : $requested;

        if ($size < 1) {
            throw PageSizeOutOfRange::belowMinimum(perPage: $size)->causedByRequest();
        }

        if ($size > $this->maxPerPage) {
            throw PageSizeOutOfRange::aboveMaximum(maximum: $this->maxPerPage, perPage: $size)->causedByRequest();
        }

        return $size;
    }

    /**
     * Returns the declared parameters the request carries, preserved in every navigation URI.
     *
     * @param array<array-key, mixed> $parameters The query parameters parsed from the request.
     * @return PreservedParameters The declared parameters present in the request, in the request order.
     * @throws PreservedParameterIsInvalid If a declared parameter carries a value that is not a string or a
     * nested array of strings.
     */
    public function preservedFor(array $parameters): PreservedParameters
    {
        try {
            return PreservedParameters::from(parameters: array_intersect_key($parameters, $this->preserved));
        } catch (PreservedParameterIsInvalid $failure) {
            throw $failure->causedByRequest();
        }
    }

    /**
     * Returns the sort echoed in every navigation link, the submitted sort completed when the tie-breaker is echoed.
     *
     * <p>By default the links echo the sort exactly as the client sent it. When the schema echoes the
     * tie-breaker, a submitted sort that does not order by the tie-breaker field is completed by it, in
     * the direction of the last order, so the links carry the effective sort. A request carrying no sort
     * is echoed with no sort either way.</p>
     *
     * @param Sort $sort The incoming sort parsed from the request.
     * @return Sort The sort every navigation link carries.
     */
    public function echoedSortFor(Sort $sort): Sort
    {
        return $this->echoesTieBreaker && !$sort->isEmpty() ? $this->tieBreaker->complete(sort: $sort) : $sort;
    }

    /**
     * Returns a copy of the Schema with the maximum number of fields a client sort may carry replaced.
     *
     * <p>The maximum is 10 by default, and 0 refuses every client sort. The default sort and the
     * tie-breaker that completes the effective sort do not count, since the client sends neither.</p>
     *
     * @param int $maxSortFields The maximum number of fields a client sort may carry.
     * @return Schema A copy carrying the new maximum.
     * @throws SortFieldLimitIsNegative If the maximum is less than 0.
     */
    public function maxSortFields(int $maxSortFields): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields->withMaximum(maximum: $maxSortFields),
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns the validated comparisons read from the filter.
     *
     * <p>By default the filter must be a single comparison or an AND group of comparisons, and any
     * other shape is rejected. When the schema allows disjunction, every comparison leaf of the
     * filter tree is validated regardless of the connective, and the consumer reads the tree from
     * <code>Criteria::filter()</code> to render it.</p>
     *
     * @param Filter $filter The incoming filter parsed from the request.
     * @param string $expression The raw filter query string, rendered in shape-violation messages.
     * @return list<Comparison> The validated comparison leaves in filter order.
     * @throws FilterShapeNotSupported If disjunction is not allowed and the filter is not an AND group.
     * @throws FilterFieldNotAllowed If a comparison targets a field that was never allowed.
     * @throws FilterOperatorNotAllowed If a comparison uses an operator not allowed for its field.
     * @throws FilterValueNotAllowed If a compared value falls outside the permitted set or kind.
     */
    public function comparisonsFor(Filter $filter, string $expression): array
    {
        /** @var list<Comparison> $comparisons */
        $comparisons = $this->allowsDisjunction
            ? Conjunction::leaves(filter: $filter)
            : Conjunction::from(filter: $filter, expression: $expression);

        return array_map(
            fn(Comparison $comparison): Comparison => $this->allowed->permit(comparison: $comparison),
            $comparisons
        );
    }

    /**
     * Returns a copy of the Schema with the default page size replaced.
     *
     * @param int $defaultPerPage The page size applied when the query omits one.
     * @return Schema A copy of the schema carrying the new default page size.
     * @throws PageSizeOutOfRange If the default is below 1 or above the maximum page size.
     */
    public function defaultPerPage(int $defaultPerPage): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema whose navigation links echo the submitted sort completed by the tie-breaker.
     *
     * <p>By default the links echo the sort exactly as the client sent it, while the effective sort gains
     * the tie-breaker. Once echoed, a submitted sort that does not order by the tie-breaker field reaches
     * every navigation link completed by it, the self link included, so the links carry the same order the
     * store applies. A request carrying no sort still renders links without one. Without a declared
     * tie-breaker the echoed sort is the submitted sort, and the declaration order of the two does not
     * matter.</p>
     *
     * @return Schema A copy whose navigation links echo the submitted sort completed by the tie-breaker.
     */
    public function echoTieBreaker(): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: true,
            allowsDisjunction: $this->allowsDisjunction
        );
    }

    /**
     * Returns a copy of the Schema accepting OR groups and nested groups in the filter.
     *
     * @return Schema A copy that no longer rejects a disjunction in the filter shape.
     */
    public function allowDisjunction(): Schema
    {
        return new Schema(
            allowed: $this->allowed,
            byDefault: $this->byDefault,
            preserved: $this->preserved,
            cursorKeys: $this->cursorKeys,
            maxPerPage: $this->maxPerPage,
            tieBreaker: $this->tieBreaker,
            defaultPerPage: $this->defaultPerPage,
            sortableFields: $this->sortableFields,
            echoesTieBreaker: $this->echoesTieBreaker,
            allowsDisjunction: true
        );
    }
}
