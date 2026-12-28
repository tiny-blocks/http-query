<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Links;
use TinyBlocks\HttpQuery\LogicalOperator;
use TinyBlocks\HttpQuery\Navigation;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Offset\Pagination;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Sort;
use Uri\Rfc3986\Uri;

final class LinksTest extends TestCase
{
    #[DataProvider('baseUris')]
    public function testToArrayWhenBaseUriGivenThenTheLinkKeepsItsParts(string $baseUri, string $template): void
    {
        /** @Given a base URI and the place its link gives to the written parameters */

        /** @When rendering the navigation over that base URI */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL),
            baseUri: $baseUri,
            navigation: Navigation::empty(),
            preserved: PreservedParameters::from(parameters: ['window' => ['from' => '2026-10-01']])
        );

        /** @Then the link carries each parameter once, and the fragment at the end */
        $written = 'filter=status==paid&window%5Bfrom%5D=2026-10-01&page%5Bnumber%5D=1&page%5Bsize%5D=20';

        self::assertSame(sprintf($template, $written), $links->toArray()['self']);
    }

    public function testToArrayWhenReservedCharacterInValueThenQuotesIt(): void
    {
        /** @Given a comparison whose value carries a space */
        $filter = Comparison::of(field: 'name', values: ['John Doe'], operator: Operator::EQUAL);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link renders the value within double quotes */
        self::assertSame(
            '/v1/orders?filter=name==%22John%20Doe%22&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    public function testToArrayWhenPageIsTheLastThenOmitsTheNextRelation(): void
    {
        /** @Given a criteria pointing at the twenty-fourth page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '24', 'size' => '20']])
        );

        /** @And a page carrying a total spanning twenty-four pages */
        $result = $criteria->page(items: range(1, 20), total: 480);

        /** @When rendering the navigation for the last page from its own pagination */
        $links = Links::from(
            self: Pagination::fromPage(page: 24, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: Group::none(),
            baseUri: '/v1/orders',
            navigation: $result->navigation()
        );

        /** @Then the navigation exposes the self, first, previous, and last relations in that order */
        self::assertSame([
            'self'  => '/v1/orders?page%5Bnumber%5D=24&page%5Bsize%5D=20',
            'first' => '/v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=20',
            'prev'  => '/v1/orders?page%5Bnumber%5D=23&page%5Bsize%5D=20',
            'last'  => '/v1/orders?page%5Bnumber%5D=24&page%5Bsize%5D=20'
        ], $links->toArray());

        /** @And the navigation carries no next relation */
        self::assertArrayNotHasKey('next', $links->toArray());
    }

    public function testToArrayWhenAndGroupNestedInOrThenLeavesItUnwrapped(): void
    {
        /** @Given an OR group whose first child is an AND group */
        $filter = Group::of(filters: [
            Group::of(filters: [
                Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL),
                Comparison::of(field: 'b', values: ['2'], operator: Operator::EQUAL)
            ], operator: LogicalOperator::AND),
            Comparison::of(field: 'c', values: ['3'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::OR);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link leaves the tighter-binding AND group unwrapped */
        self::assertSame(
            '/v1/orders?filter=a==1%3Bb==2%2Cc==3&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    public function testToArrayWhenQuoteAndBackslashInValueThenEscapesBoth(): void
    {
        /** @Given a comparison whose value carries a double quote and a backslash */
        $filter = Comparison::of(field: 'name', values: ['a"b\\c'], operator: Operator::EQUAL);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link escapes the quote and the backslash within the double-quoted value */
        self::assertSame(
            '/v1/orders?filter=name==%22a%5C%22b%5C%5Cc%22&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    #[DataProvider('groupsWithEmptyChildren')]
    public function testToArrayWhenGroupHasAnEmptyChildThenTheLinkLeavesItOut(Group $group, string $expected): void
    {
        /** @Given a group with an empty child and the filter its link carries */

        /** @When rendering the navigation for a page carrying that group */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $group,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link carries the other children only */
        $template = '/v1/orders?%spage%%5Bnumber%%5D=1&page%%5Bsize%%5D=20';

        self::assertSame(sprintf($template, $expected), $links->toArray()['self']);
    }

    public function testToArrayWhenInListFilterThenRendersParenthesizedValues(): void
    {
        /** @Given an IN comparison carrying several values */
        $filter = Comparison::of(field: 'role', values: ['admin', 'user'], operator: Operator::IN);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link wraps the comma-joined values in parentheses */
        self::assertSame(
            '/v1/orders?filter=role=in=(admin%2Cuser)&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    public function testToArrayWhenOrGroupNestedInAndThenWrapsItInParentheses(): void
    {
        /** @Given an AND group whose first child is an OR group */
        $filter = Group::of(filters: [
            Group::of(filters: [
                Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL),
                Comparison::of(field: 'b', values: ['2'], operator: Operator::EQUAL)
            ], operator: LogicalOperator::OR),
            Comparison::of(field: 'c', values: ['3'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::AND);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link wraps the tighter-binding OR group in parentheses */
        self::assertSame(
            '/v1/orders?filter=(a==1%2Cb==2)%3Bc==3&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    public function testToArrayWhenPageIsTheFirstThenOmitsThePreviousRelation(): void
    {
        /** @Given a criteria pointing at the first page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '1', 'size' => '20']])
        );

        /** @And a page carrying a total spanning twenty-four pages */
        $result = $criteria->page(items: range(1, 20), total: 480);

        /** @When rendering the navigation for the first page from its own pagination */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: Group::none(),
            baseUri: '/v1/orders',
            navigation: $result->navigation()
        );

        /** @Then the navigation exposes the self, first, next, and last relations in that order */
        self::assertSame([
            'self'  => '/v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=20',
            'first' => '/v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=20',
            'next'  => '/v1/orders?page%5Bnumber%5D=2&page%5Bsize%5D=20',
            'last'  => '/v1/orders?page%5Bnumber%5D=24&page%5Bsize%5D=20'
        ], $links->toArray());

        /** @And the navigation carries no previous relation */
        self::assertArrayNotHasKey('prev', $links->toArray());
    }

    public function testToArrayWhenSliceMiddleThenExposesSelfFirstPrevAndNext(): void
    {
        /** @Given a criteria at a middle page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a slice fetched for the page size plus one so a next page exists */
        $result = $criteria->slice(items: range(1, 21));

        /** @When rendering the navigation preserving a filter and a sort */
        $links = Links::from(
            self: Pagination::fromPage(page: 3, perPage: 20),
            sort: Sort::fromExpression(expression: '-created_at,id'),
            filter: Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL),
            baseUri: '/v1/orders',
            navigation: $result->navigation()
        );

        /** @Then the navigation exposes the self, first, previous, and next relations preserving filter and sort */
        self::assertSame([
            'self'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=3&page%5Bsize%5D=20',
            'first' => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            'prev'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=2&page%5Bsize%5D=20',
            'next'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=4&page%5Bsize%5D=20'
        ], $links->toArray());
    }

    public function testToArrayWhenOrGroupFilterThenJoinsChildrenWithTheOrToken(): void
    {
        /** @Given an OR group of two comparisons */
        $filter = Group::of(filters: [
            Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL),
            Comparison::of(field: 'b', values: ['2'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::OR);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link joins the children with the OR token */
        self::assertSame(
            '/v1/orders?filter=a==1%2Cb==2&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    public function testToArrayWhenSliceMiddleThenCarriesAFirstButNoLastRelation(): void
    {
        /** @Given a criteria pointing at a middle page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a slice fetched for the page size plus one so a next page exists */
        $result = $criteria->slice(items: range(1, 21));

        /** @When rendering the navigation for the slice from its own pagination */
        $links = Links::from(
            self: Pagination::fromPage(page: 3, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: Group::none(),
            baseUri: '/v1/orders',
            navigation: $result->navigation()
        );

        /** @Then the navigation carries a first relation */
        self::assertArrayHasKey('first', $links->toArray());

        /** @And the navigation carries no last relation */
        self::assertArrayNotHasKey('last', $links->toArray());
    }

    public function testToArrayWhenAndGroupFilterThenJoinsChildrenWithTheAndToken(): void
    {
        /** @Given an AND group of two comparisons */
        $filter = Group::of(filters: [
            Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL),
            Comparison::of(field: 'b', values: ['2'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::AND);

        /** @When rendering the navigation for a page carrying that filter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        );

        /** @Then the self link joins the children with the AND token */
        self::assertSame(
            '/v1/orders?filter=a==1%3Bb==2&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            $links->toArray()['self']
        );
    }

    public function testToArrayWhenThousandPreservedValuesGivenThenTheBaseUriRepeatsNone(): void
    {
        /** @Given a list of a thousand values followed by another preserved parameter */
        $preserved = PreservedParameters::from(parameters: [
            'ids'  => array_fill(0, 1000, '7'),
            'zone' => 'UTC'
        ]);

        /** @When rendering the navigation over a base URI that carries that last parameter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: Group::none(),
            baseUri: '/v1/orders?zone=BRT&tenant=7',
            navigation: Navigation::empty(),
            preserved: $preserved
        );

        /** @Then the link keeps only the parameter that the base URI alone carries */
        self::assertStringStartsWith('/v1/orders?tenant=7&ids%5B0%5D=7&', $links->toArray()['self']);
    }

    public function testToArrayWhenFilterSortAndPreservedParametersGivenThenEveryLinkIsAValidUri(): void
    {
        /** @Given a navigation exposing the next page */
        $navigation = Navigation::empty()->with(
            target: Pagination::fromPage(page: 2, perPage: 20),
            relation: LinkRelation::NEXT
        );

        /** @When rendering it with brackets, semicolons, and commas in every parameter */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: '-created_at,id'),
            filter: Comparison::of(field: 'name', values: ['[a];b', 'c,d'], operator: Operator::IN),
            baseUri: '/v1/orders',
            navigation: $navigation,
            preserved: PreservedParameters::from(parameters: ['window' => ['[from]' => '[1;2,3]']])
        );

        /** @Then the self link is a URI of RFC 3986 */
        self::assertNotNull(Uri::parse($links->toArray()['self']));

        /** @And so is the next one */
        self::assertNotNull(Uri::parse($links->toArray()['next']));
    }

    public function testToHeaderWhenPageInTheMiddleThenFoldsEveryRelationIntoOneCommaJoinedValue(): void
    {
        /** @Given a criteria at a middle page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a page carrying a total spanning twenty-four pages */
        $result = $criteria->page(items: range(1, 20), total: 480);

        /** @When rendering the navigation as an RFC 8288 Link header preserving a filter and a sort */
        $header = Links::from(
            self: Pagination::fromPage(page: 3, perPage: 20),
            sort: Sort::fromExpression(expression: '-created_at,id'),
            filter: Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL),
            baseUri: '/v1/orders',
            navigation: $result->navigation()
        )->toHeader();

        /** @Then every present relation is folded into one comma-joined Link header value */
        self::assertSame(['Link' => [implode(', ', [
            '</v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=3&page%5Bsize%5D=20>; rel="self"',
            '</v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="first"',
            '</v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=2&page%5Bsize%5D=20>; rel="prev"',
            '</v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=4&page%5Bsize%5D=20>; rel="next"',
            '</v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=24&page%5Bsize%5D=20>; rel="last"'
        ])]], $header->toArray());
    }

    public function testToArrayWhenPageInTheMiddleThenExposesEveryRelationPreservingFilterAndSort(): void
    {
        /** @Given a criteria at a middle page */
        $criteria = Criteria::fromQueryWithDefaultSchema(
            request: Query::from(parameters: ['page' => ['number' => '3', 'size' => '20']])
        );

        /** @And a page carrying a total spanning twenty-four pages */
        $result = $criteria->page(items: range(1, 20), total: 480);

        /** @When rendering the navigation preserving a filter and a sort */
        $links = Links::from(
            self: Pagination::fromPage(page: 3, perPage: 20),
            sort: Sort::fromExpression(expression: '-created_at,id'),
            filter: Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL),
            baseUri: '/v1/orders',
            navigation: $result->navigation()
        );

        /** @Then the navigation exposes every relation in semantic order preserving filter and sort */
        self::assertSame([
            'self'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=3&page%5Bsize%5D=20',
            'first' => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            'prev'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=2&page%5Bsize%5D=20',
            'next'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=4&page%5Bsize%5D=20',
            'last'  => '/v1/orders?filter=status==paid&sort=-created_at%2Cid&page%5Bnumber%5D=24&page%5Bsize%5D=20'
        ], $links->toArray());
    }

    public function testToArrayWhenPreservedParametersGivenThenEveryUriCarriesThemBeforeThePagination(): void
    {
        /** @Given the parameters every navigation URI preserves */
        $preserved = PreservedParameters::from(parameters: ['from' => '2026-10-01', 'to' => '2026-10-31']);

        /** @And a navigation exposing the next page */
        $navigation = Navigation::empty()->with(
            target: Pagination::fromPage(page: 2, perPage: 20),
            relation: LinkRelation::NEXT
        );

        /** @When rendering the navigation for a sorted page carrying those parameters */
        $links = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: 'id'),
            filter: Group::none(),
            baseUri: '/v1/overrides',
            navigation: $navigation,
            preserved: $preserved
        );

        /** @Then the self and next links carry the parameters between the sort and the pagination */
        self::assertSame([
            'self' => '/v1/overrides?sort=id&from=2026-10-01&to=2026-10-31&page%5Bnumber%5D=1&page%5Bsize%5D=20',
            'next' => '/v1/overrides?sort=id&from=2026-10-01&to=2026-10-31&page%5Bnumber%5D=2&page%5Bsize%5D=20'
        ], $links->toArray());
    }

    public function testToArrayWhenValueCarriesUnsafeAndStructuralCharactersThenEncodesOnlyTheUnsafeOnes(): void
    {
        /** @Given a comparison whose value carries query-unsafe and RSQL-structural characters */
        $filter = Comparison::of(field: 'name', values: ["a&b#c%d=e;f,g(h)i!j k\r\n"], operator: Operator::EQUAL);

        /** @When rendering the self link for a page carrying that filter */
        $self = Links::from(
            self: Pagination::fromPage(page: 1, perPage: 20),
            sort: Sort::fromExpression(expression: ''),
            filter: $filter,
            baseUri: '/v1/orders',
            navigation: Navigation::empty()
        )->toArray()['self'];

        /** @Then only the characters that are safe in a query and in a Link header stay readable */
        $template = '/v1/orders?filter=%s&page%%5Bnumber%%5D=1&page%%5Bsize%%5D=20';

        self::assertSame(sprintf($template, 'name==%22a%26b%23c%25d=e%3Bf%2Cg(h)i!j%20k%0D%0A%22'), $self);

        /** @And URL-decoding the link recovers the filter with its value within double quotes */
        self::assertSame(
            "/v1/orders?filter=name==\"a&b#c%d=e;f,g(h)i!j k\r\n\"&page[number]=1&page[size]=20",
            rawurldecode($self)
        );
    }

    public static function baseUris(): array
    {
        return [
            'Path'                      => [
                'baseUri'  => '/v1/orders',
                'template' => '/v1/orders?%s'
            ],
            'Query'                     => [
                'baseUri'  => '/v1/orders?tenant=7&ids[]=1&ids[]=2',
                'template' => '/v1/orders?tenant=7&ids[]=1&ids[]=2&%s'
            ],
            'Fragment'                  => [
                'baseUri'  => '/v1/orders#top?tenant=7#end',
                'template' => '/v1/orders?%s#top?tenant=7#end'
            ],
            'Empty query'               => [
                'baseUri'  => '/v1/orders?',
                'template' => '/v1/orders?%s'
            ],
            'Query and fragment'        => [
                'baseUri'  => 'https://api.example.com/v1/orders?tenant=7?b#top',
                'template' => 'https://api.example.com/v1/orders?tenant=7?b&%s#top'
            ],
            'Query of the request'      => [
                'baseUri'  => '/v1/orders?tenant=7&filter=status==paid&window%5Bfrom%5D=2026-10-01&page%5Bsize%5D=20',
                'template' => '/v1/orders?tenant=7&%s'
            ],
            'Only written parameters'   => [
                'baseUri'  => '/v1/orders?page[number]=9&window[to]=2026-10-31&&sort=id',
                'template' => '/v1/orders?%s'
            ],
            'Names that start the same' => [
                'baseUri'  => '/v1/orders?pages=9&sorted=1&filters&windows[from]=1',
                'template' => '/v1/orders?pages=9&sorted=1&filters&windows[from]=1&%s'
            ]
        ];
    }

    public static function groupsWithEmptyChildren(): array
    {
        $paid = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);
        $total = Comparison::of(field: 'total', values: ['7'], operator: Operator::EQUAL);
        $empty = Group::of(filters: [Group::none()], operator: LogicalOperator::OR);
        $filter = 'filter=status==paid%3Btotal==7&';

        return [
            'First'  => [
                'group'    => Group::of(filters: [Group::none(), $paid, $total], operator: LogicalOperator::AND),
                'expected' => $filter
            ],
            'Middle' => [
                'group'    => Group::of(filters: [$paid, $empty, $total], operator: LogicalOperator::AND),
                'expected' => $filter
            ],
            'Last'   => [
                'group'    => Group::of(filters: [$paid, $total, Group::none()], operator: LogicalOperator::AND),
                'expected' => $filter
            ],
            'Every'  => [
                'group'    => Group::of(filters: [Group::none(), $empty], operator: LogicalOperator::AND),
                'expected' => ''
            ]
        ];
    }
}
