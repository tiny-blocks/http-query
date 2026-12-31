# Http Query

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-query/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Schema](#schema)
    + [Offset\Criteria](#offsetcriteria)
    + [Offset\Page](#offsetpage)
    + [Offset\Slice](#offsetslice)
    + [Cursor\Criteria](#cursorcriteria)
    + [Cursor\Keyset](#cursorkeyset)
    + [Cursor\Page](#cursorpage)
    + [Token](#token)
    + [Limit](#limit)
    + [Filter](#filter)
    + [Comparison](#comparison)
    + [Group](#group)
    + [Operator](#operator)
    + [LogicalOperator](#logicaloperator)
    + [ValueKind](#valuekind)
    + [Sort](#sort)
    + [Order](#order)
    + [Direction](#direction)
    + [SqlClause](#sqlclause)
    + [FilterColumns](#filtercolumns)
    + [FilterColumn](#filtercolumn)
    + [Filters](#filters)
    + [SeekClause](#seekclause)
    + [SortClause](#sortclause)
    + [Every](#every)
    + [Fragment](#fragment)
    + [OperatorRenderer](#operatorrenderer)
    + [Links](#links)
    + [Navigation](#navigation)
    + [NavigationTarget](#navigationtarget)
    + [HttpQuery\Pagination](#httpquerypagination)
    + [Offset\Pagination](#offsetpagination)
    + [Cursor\Pagination](#cursorpagination)
    + [PreservedParameters](#preservedparameters)
    + [ChangeFeed](#changefeed)
    + [FeedPage](#feedpage)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

[Http Query](https://tiny-blocks.github.io/http-query/) adds filtering, sorting, and pagination to HTTP endpoints that
list a collection. You declare what a request may ask, and the library validates the query string, gives you typed
values and SQL fragments with bound parameters, and renders a response with the `data`, `meta`, and `links` members of
JSON:API and an RFC 8288 `Link` header.

It works with any PSR-7 request and never connects to a database. You run the query and hand over the rows.

## Installation

```bash
composer require tiny-blocks/http-query
```

## How to use

A `Schema` declares what a client may ask, a `Criteria` is a request validated against it, and a page renders the
response.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\SortClause;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

# Declare what a client may ask.
$schema = Schema::create()
    ->sortable(fields: ['id', 'created_at'])
    ->filterable(field: 'total', operators: [Operator::GREATER_THAN_OR_EQUAL], valueKind: ValueKind::INTEGER)
    ->filterable(field: 'status', operators: [Operator::EQUAL, Operator::IN], allowedValues: ['paid', 'pending'])
    ->defaultSort(sort: Sort::fromExpression(expression: '-created_at'));

# Validate the request.
$request = new ServerRequest('GET', '/v1/orders?filter=status==paid;total=ge=100&page[number]=2&page[size]=1');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

# Render the SQL fragments, and run the query with your own connection.
$columns = FilterColumns::create()
    ->plain(field: 'total', column: 'ord.total')
    ->plain(field: 'status', column: 'ord.status')
    ->plain(field: 'created_at', column: 'ord.created_at');

$where = Filters::from(columns: $columns, comparisons: $criteria->comparisons());
$order = SortClause::from(orders: $criteria->sort()->orders(), columns: $columns);

$where->sql();                   # ord.status = :filter_0 AND ord.total >= :filter_1
$where->parameters();            # ['filter_0' => 'paid', 'filter_1' => '100']
$order->sql();                   # ord.created_at DESC
$criteria->limit()->toInteger(); # 1
$criteria->offset();             # 1

# Render the response from the rows and the total.
$page = $criteria->page(items: [['id' => 4821, 'status' => 'paid']], total: 3);

echo $page->toResponse(baseUri: '/v1/orders')->getBody();
```

```json
{
    "data": [{"id": 4821, "status": "paid"}],
    "meta": {
        "total": 3,
        "per_page": 1,
        "total_pages": 3,
        "current_page": 2,
        "has_next": true,
        "has_previous": true
    },
    "links": {
        "self": "/v1/orders?filter=status==paid%3Btotal=ge=100&page%5Bnumber%5D=2&page%5Bsize%5D=1",
        "first": "/v1/orders?filter=status==paid%3Btotal=ge=100&page%5Bnumber%5D=1&page%5Bsize%5D=1",
        "prev": "/v1/orders?filter=status==paid%3Btotal=ge=100&page%5Bnumber%5D=1&page%5Bsize%5D=1",
        "next": "/v1/orders?filter=status==paid%3Btotal=ge=100&page%5Bnumber%5D=3&page%5Bsize%5D=1",
        "last": "/v1/orders?filter=status==paid%3Btotal=ge=100&page%5Bnumber%5D=3&page%5Bsize%5D=1"
    }
}
```

The request is the one of `nyholm/psr7`. Any PSR-7 request works as long as its `getQueryParams()` holds the query, and
one built by hand may need `withQueryParams()`.

The short examples below use the names of this one, or of the complete example of their class. The classes are in
`TinyBlocks\HttpQuery`, the ones that render SQL in its `Clause` namespace, and the ones of each kind of pagination in
`Offset` and `Cursor`.

The exceptions are in `TinyBlocks\HttpQuery\Exceptions`. All of them implement `HttpQueryFailure`. The [FAQ](#faq) shows
how to answer a request with one of them.

### Schema

What a client may ask of an endpoint. It is immutable, so keep the instance that each of its methods returns. A request
is read from these query parameters:

| Query parameter                 | Holds                                 | Without it        |
|---------------------------------|---------------------------------------|-------------------|
| `filter`                        | One [Filter](#filter) expression.     | No filter.        |
| `sort`                          | One [Sort](#sort) expression.         | The default sort. |
| `page[size]`                    | The number of rows.                   | `20`.             |
| `page[number]`, in offset pages | The page, from `1` on.                | `1`.              |
| `page[cursor]`, in cursor pages | The `next` cursor of the page before. | The first page.   |

The names are fixed. A parameter of the table with a wrong value is refused, and one with any other name is ignored,
except a member of `page`.

#### Schema::create

Creates a schema that accepts no filter and no sort, with pages of `20` rows by default and `100` at most.

```php
$schema = Schema::create()->sortable(fields: ['created_at'])->defaultPerPage(defaultPerPage: 50);
$schema->pageSizeFor(requested: null); # 50
```

#### Schema::default

Does the same as [Schema::create](#schemacreate).

```php
Schema::default() == Schema::create(); # true
```

#### Schema::filterable

Allows a field and its [operators](#operator). `allowedValues` lists the accepted values, and `valueKind` tells their
[ValueKind](#valuekind). Declare one of them for every field that is not free text, so a wrong value is refused before
it reaches the database.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->filterable(field: 'id', operators: [Operator::IN], valueKind: ValueKind::UUID)
    ->filterable(field: 'name', operators: [Operator::EQUAL, Operator::STARTS_WITH])
    ->filterable(field: 'status', operators: [Operator::EQUAL], allowedValues: ['paid', 'pending']);

$request = new ServerRequest('GET', '/v1/orders?filter=status==paid;name=sw=jo');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

count($criteria->comparisons()); # 2
```

Declare each field once, because another call for the same field is ignored.

#### Schema::allowDisjunction

Accepts OR and groups inside groups in the [Filter](#filter). Without it, only one comparison or several joined with `;`
are accepted.

**Read this filter with [Offset\Criteria::filter](#offsetcriteriafilter).** The list of `comparisons()` loses the
groups, so a query built from it returns the wrong rows.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()
    ->filterable(field: 'total', operators: [Operator::GREATER_THAN])
    ->filterable(field: 'status', operators: [Operator::EQUAL])
    ->allowDisjunction();

$request = new ServerRequest('GET', '/v1/orders?filter=status==paid,(status==pending;total=gt=100)');
$filter = Criteria::fromQuery(schema: $schema, request: $request)->filter();

$columns = FilterColumns::create()
    ->plain(field: 'total', column: 'ord.total')
    ->plain(field: 'status', column: 'ord.status');

$where = Filters::fromTree(filter: $filter, columns: $columns);

$where->sql(); # (ord.status = :filter_0 OR (ord.status = :filter_1 AND ord.total > :filter_2))
```

#### Schema::sortable

Lists the fields a client may sort by. The sort of the request replaces the [default one](#schemadefaultsort).

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['name', 'created_at']);
$request = new ServerRequest('GET', '/v1/orders?sort=-created_at');

Criteria::fromQuery(schema: $schema, request: $request)->sort()->toExpression(); # -created_at
```

#### Schema::defaultSort

Sets the [Sort](#sort) for a request without one. Its fields do not have to be `sortable`.

```php
$newestFirst = Schema::create()->defaultSort(sort: Sort::fromExpression(expression: '-created_at,id'));
```

#### Schema::tieBreaker

Completes every sort with a unique field. A sort by a field that repeats, such as a date, has no stable order, so a row
can appear on two pages or on none. A client may also sort by this field without `sortable`.

| Sort               | With `tieBreaker(field: 'id')`                               |
|--------------------|--------------------------------------------------------------|
| `-created_at`      | `-created_at,-id`. It takes the direction of the last field. |
| `-created_at,name` | `-created_at,name,id`                                        |
| `id,-name`         | `id,-name`. It is already there.                             |
| None               | `id`                                                         |

```php
$sorted = new ServerRequest('GET', '/v1/orders?sort=-created_at');
$criteria = Criteria::fromQuery(schema: $schema->tieBreaker(field: 'id'), request: $sorted);
$criteria->sort()->toExpression(); # -created_at,-id
```

Raises `SortExpressionIsInvalid` when the field is empty, starts with a minus, or has a character that is not a letter,
a digit, `_`, `.`, or `-`.

#### Schema::echoTieBreaker

Makes the links show the completed sort. Without it, they repeat the sort as the client sent it. A request without a
sort has none in its links either way.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['created_at'])->tieBreaker(field: 'id')->echoTieBreaker();
$request = new ServerRequest('GET', '/v1/orders?sort=-created_at');
$page = Criteria::fromQuery(schema: $schema, request: $request)->page(items: [], total: 0);
$response = $page->toResponse(baseUri: '/v1/orders');

$response->getHeaderLine('Link'); # </v1/orders?sort=-created_at%2C-id&page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="self"
```

#### Schema::maxSortFields

Limits how many fields a client may sort by, `10` by default. `0` refuses any sort of the client. The default sort and
the tie-breaker do not count.

```php
$schema = Schema::create()->sortable(fields: ['name', 'created_at'])->maxSortFields(maxSortFields: 1);
```

Raises `SortFieldLimitIsNegative` when the limit is below zero.

#### Schema::maxPerPage

Sets the largest page size a client may ask, `100` by default.

```php
Schema::create()->maxPerPage(maxPerPage: 10)->pageSizeFor(requested: null); # 10
```

Raises `PageSizeOutOfRange` when it is below 1, or below the size given to
[Schema::defaultPerPage](#schemadefaultperpage).

#### Schema::defaultPerPage

Sets the page size of a request without one. When it is omitted, it is `20`, or the maximum when that is smaller.

```php
$large = Schema::create()->maxPerPage(maxPerPage: 500)->defaultPerPage(defaultPerPage: 200);
Criteria::fromQuery(schema: $large, request: new ServerRequest('GET', '/v1/orders'))->limit()->toInteger(); # 200
```

Raises `PageSizeOutOfRange` when it is below 1 or above the maximum, so declare the maximum first.

#### Schema::preserving

Makes the links keep other query parameters of the endpoint, such as a period. **Without it, whoever follows a link
loses them.** Declaring `window` also keeps `window[from]` and `window[to]`. Another call replaces the list.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->preserving(parameters: ['from']);
$request = new ServerRequest('GET', '/v1/orders?from=2026-10-01');
$page = Criteria::fromQuery(schema: $schema, request: $request)->page(items: [], total: 0);
$response = $page->toResponse(baseUri: '/v1/orders');

$response->getHeaderLine('Link'); # </v1/orders?from=2026-10-01&page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="self"
```

Raises `PreservedParameterIsInvalid` when a name is empty, has brackets, or is `filter`, `sort`, or `page`.

#### Schema::cursorKey

Tells the [ValueKind](#valuekind) of the cursor values of a field. **A cursor is encoded, but not encrypted or signed,
so a client can read and forge its values.** Declare the kind of each field of the sort, so a value of another kind is
refused before it reaches the database. The kind describes the value as your rows hold it. A field without a kind is not
checked, and a null always passes.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()->tieBreaker(field: 'id')->cursorKey(field: 'id', valueKind: ValueKind::UUID);

$template = '/v1/orders?page[cursor]=%s';
$forged = Token::fromKeys(keys: ['not-a-uuid'])->toString();

try {
    Criteria::fromQuery(schema: $schema, request: new ServerRequest('GET', sprintf($template, $forged)));
} catch (CursorIsInvalid $exception) {
    echo $exception->field(); # id
}
```

#### Schema::cursorFor

Validates a cursor that came in another parameter, such as `after`, against each [Schema::cursorKey](#schemacursorkey),
and returns it bound to the sort. It serves a [ChangeFeed](#changefeed). An endpoint that reads the cursor from
`page[cursor]` does not need it.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$after = Token::fromKeys(keys: ['2026-01-15 10:30:00', 42])->toString();

$schema = Schema::create()->cursorKey(field: 'changed_at', valueKind: ValueKind::DATETIME);
$sort = Sort::fromExpression(expression: 'changed_at,id');
$cursor = $schema->cursorFor(sort: $sort, cursor: Token::from(token: $after));

$cursor->keyedBy(fields: $sort->fields()); # ['changed_at' => '2026-01-15 10:30:00', 'id' => 42]
```

Raises `CursorIsInvalid` as [Cursor\Criteria::fromQuery](#cursorcriteriafromquery) does.

#### Schema::sortFor

Returns the sort to apply for the one a client sent: that one, or the default, completed by the tie-breaker. A
`Criteria` calls it, and also the methods below. Call them yourself only when you read the request without a `Criteria`.

```php
$schema->sortFor(sort: Sort::fromExpression(expression: 'id'))->toExpression(); # id
$schema->sortFor(sort: Sort::fromExpression(expression: ''))->toExpression();   # -created_at
```

Raises `SortFieldNotAllowed` and `SortExpressionIsInvalid` as [Offset\Criteria::fromQuery](#offsetcriteriafromquery)
does.

#### Schema::echoedSortFor

Returns the sort that the links show for the one a client sent, by the rule of
[Schema::echoTieBreaker](#schemaechotiebreaker).

```php
$completed = $schema->tieBreaker(field: 'id')->echoTieBreaker();
$completed->echoedSortFor(sort: Sort::fromExpression(expression: '-created_at'))->toExpression(); # -created_at,-id
$completed->echoedSortFor(sort: Sort::fromExpression(expression: ''))->isEmpty();                 # true
```

#### Schema::comparisonsFor

Validates a parsed filter and returns its comparisons.

```php
$large = Comparison::of(field: 'total', values: ['100'], operator: Operator::GREATER_THAN_OR_EQUAL);
$comparisons = $schema->comparisonsFor(filter: $large, expression: $large->toExpression());
$comparisons[0]->firstValue(); # 100
```

Raises `FilterShapeNotSupported`, `FilterFieldNotAllowed`, `FilterOperatorNotAllowed`, and `FilterValueNotAllowed` as
[Offset\Criteria::fromQuery](#offsetcriteriafromquery) does.

#### Schema::pageSizeFor

Returns the page size for the one a client asked, or the default for `null`.

```php
Schema::create()->pageSizeFor(requested: null); # 20
```

Raises `PageSizeOutOfRange` when the size is below 1 or above the maximum.

#### Schema::preservedFor

Returns the [PreservedParameters](#preservedparameters) of a request, from its query parameters.

```php
$parameters = ['from' => '2026-10-01', 'page' => ['number' => '2']];
$preserved = $schema->preserving(parameters: ['from'])->preservedFor(parameters: $parameters);
$preserved->toQueryString(); # from=2026-10-01
```

Raises `PreservedParameterIsInvalid` when the value of a declared one is neither a string nor a nested array of strings.

### Offset\Criteria

A request of an endpoint with numbered pages, validated. [Cursor\Criteria](#cursorcriteria) is the one of the other
kind, and the [FAQ](#faq) helps to choose.

#### Offset\Criteria::fromQuery

Validates the request against the [Schema](#schema).

```php
$request = new ServerRequest('GET', '/v1/orders?sort=-id&page[number]=3&page[size]=10');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);
$criteria->offset(); # 20
```

About the page, it raises:

* `PageParameterIsInvalid` when `page` is a plain value or a list, such as `page=3`.
* `PageMemberNotAllowed` when `page` has another member, such as `page[limit]` or `page[cursor]`.
* `PageSizeOutOfRange` when the size is not an integer, is below 1, or is above the maximum.
* `PageNumberOutOfRange` when the number is not an integer, is below 1, or has an offset that does not fit in an `int`.

About the filter:

* `FilterExpressionIsInvalid` when the expression cannot be read.
* `FilterShapeNotSupported` when it has an OR or a group, without [Schema::allowDisjunction](#schemaallowdisjunction).
* `FilterFieldNotAllowed` when the field is not `filterable`.
* `FilterOperatorNotAllowed` when the operator is not declared for the field.
* `FilterValueNotAllowed` when a value is not in the list or not of the kind.

About the sort:

* `SortFieldNotAllowed` when the field is not `sortable`.
* `SortExpressionIsInvalid` when it cannot be read, repeats a field, or exceeds [the limit](#schemamaxsortfields).

It also raises `PreservedParameterIsInvalid` as [Schema::preservedFor](#schemapreservedfor) does.
`FilterFieldNotAllowed`, `FilterOperatorNotAllowed`, `FilterValueNotAllowed`, and `SortFieldNotAllowed` give the name of
the field in `field()`.

#### Offset\Criteria::fromQueryWithDefaultSchema

Validates the request of an endpoint without filters and sorts. It has the default page sizes and refuses any `filter`
or `sort`.

```php
Criteria::fromQueryWithDefaultSchema(request: new ServerRequest('GET', '/v1/orders'))->limit()->toInteger(); # 20
```

It raises the exceptions of [Offset\Criteria::fromQuery](#offsetcriteriafromquery).

#### Offset\Criteria::comparisons

Returns the validated filter as a list of [Comparison](#comparison), all of them joined with AND. It is empty without a
filter. [Filters::from](#filtersfrom) renders the list as SQL. Read it yourself for any other kind of store.

```php
$criteria->comparisons()[0]->field();      # status
$criteria->comparisons()[0]->firstValue(); # paid
```

#### Offset\Criteria::filter

Returns the validated filter as a tree, a [Filter](#filter). Use it when the schema has
[Schema::allowDisjunction](#schemaallowdisjunction).

```php
$where = Filters::fromTree(filter: $criteria->filter(), columns: $columns);
$where->sql(); # (ord.status = :filter_0 AND ord.total >= :filter_1)
```

#### Offset\Criteria::sort

Returns the [Sort](#sort) to apply, already completed. [SortClause](#sortclause) renders it as SQL.

```php
$criteria->sort()->toExpression(); # -created_at
```

#### Offset\Criteria::limit

Returns the page size, a [Limit](#limit).

```php
$criteria->limit()->toInteger(); # 1
```

#### Offset\Criteria::offset

Returns the number of rows to skip.

```php
$criteria->offset(); # 1
```

#### Offset\Criteria::page

Creates the [Offset\Page](#offsetpage) from its rows and from the total of all pages.

```php
$criteria->page(items: [['id' => 4821]], total: 3)->totalPages(); # 3
```

Raises `TotalIsNegative` when the total is below zero.

#### Offset\Criteria::slice

Creates an [Offset\Slice](#offsetslice), a page without a total, for when counting is too expensive. Fetch one row more
than the page size. The extra row tells that there is a next page and is dropped.

```php
$criteria->limit()->plusOne()->toInteger(); # 2
$slice = $criteria->slice(items: [['id' => 4821], ['id' => 4820]]);
$slice->hasNext(); # true
```

### Offset\Page

A numbered page with a total, returned by [Offset\Criteria::page](#offsetcriteriapage). The short examples use the
`$page` of the main example.

#### Offset\Page::from

Creates a page from its parts: the rows, the total, an [Offset\Pagination](#offsetpagination), and the sort, the filter,
and the [PreservedParameters](#preservedparameters) for the links. Use it when no request is involved.

```php
$page = Page::from(
    sort: Sort::fromExpression(expression: '-id'),
    items: [['id' => 4821], ['id' => 4820]],
    total: 5,
    filter: Group::none(),
    pagination: Pagination::fromPage(page: 2, perPage: 2)
);
$page->totalPages(); # 3
```

Raises `TotalIsNegative` when the total is below zero.

#### Offset\Page::items

Returns the rows, as a `Collection` of [tiny-blocks/collection](https://github.com/tiny-blocks/collection).

```php
$page->items()->first(); # ['id' => 4821, 'status' => 'paid']
```

#### Offset\Page::total

Returns the number of rows of all pages.

```php
$page->total(); # 3
```

#### Offset\Page::totalPages

Returns the number of pages.

```php
$page->totalPages();                                # 3
$criteria->page(items: [], total: 0)->totalPages(); # 0
```

#### Offset\Page::currentPage

Returns the number of this page.

```php
$page->currentPage(); # 2
```

#### Offset\Page::offset

Returns the number of rows before this page.

```php
$page->offset(); # 1
```

#### Offset\Page::hasNext

Tells whether there is a page after this one.

```php
$page->hasNext();                                              # true
$criteria->page(items: [['id' => 4820]], total: 2)->hasNext(); # false
```

#### Offset\Page::hasPrevious

Tells whether there is a page before this one.

```php
$page->hasPrevious(); # true
```

#### Offset\Page::first

Returns the [Offset\Pagination](#offsetpagination) of the first page, or `null` when there are no pages.

```php
$page->first()?->toQueryString();              # page%5Bnumber%5D=1&page%5Bsize%5D=1
$criteria->page(items: [], total: 0)->first(); # null
```

#### Offset\Page::previous

Returns the [Offset\Pagination](#offsetpagination) of the page before, or `null`. After the last page, it is the last
one.

```php
$page->previous()?->page(); # 1
```

#### Offset\Page::next

Returns the [Offset\Pagination](#offsetpagination) of the page after, or `null`.

```php
$page->next()?->page(); # 3
```

#### Offset\Page::last

Returns the [Offset\Pagination](#offsetpagination) of the last page, or `null` when there are no pages.

```php
$page->last()?->page();   # 3
$page->last()?->offset(); # 2
```

#### Offset\Page::metadata

Returns the contents of `meta`: `total`, `per_page`, `total_pages`, `current_page`, `has_next`, and `has_previous`.

```php
$page->metadata()['current_page']; # 2
$page->metadata()['total_pages'];  # 3
```

#### Offset\Page::withMetadata

Adds entries to `meta`, such as a counter of your own. Several calls add up. An entry with the name of one of the
pagination is ignored.

```php
$counted = $page->withMetadata(metadata: ['unread_count' => 7, 'per_page' => 99]);
$counted->metadata()['unread_count']; # 7
$counted->metadata()['per_page'];     # 1
```

#### Offset\Page::navigation

Returns the [Navigation](#navigation), the targets of the links: `first`, `prev`, `next`, and `last`.

```php
$targets = $page->navigation()->targets();
$targets->first()?->relation();               # LinkRelation::FIRST
$targets->last()?->target()->toQueryString(); # page%5Bnumber%5D=3&page%5Bsize%5D=1
```

#### Offset\Page::toResponse

Renders the page as a PSR-7 response: status 200, the rows in `data`, the pagination in `meta`, and the links both in
the body and in the `Link` header. The main example shows the body. A link to a page that does not exist is left out,
such as `prev` on the first page.

```php
$response = $page->toResponse(baseUri: '/v1/orders');
$response->getStatusCode();   # 200
$response->hasHeader('Link'); # true
```

Every link keeps the filter and the sort of the request, and the query of `baseUri`. To keep other parameters of the
request, use [Schema::preserving](#schemapreserving).

**A row that is an object is written with every property, the private ones included, and its `jsonSerialize` is not
called.** Build the rows as arrays when an object holds a value that must not leave the server.

Raises `LinkUriIsInvalid` when `baseUri` makes a link that is blank or has a line break or an angle bracket, and
`ResponseBodyIsNotEncodable` when a row has a value that JSON cannot carry. They are in `TinyBlocks\Http\Exceptions`. A
row that contains itself raises `TinyBlocks\Mapper\Exceptions\UnmappableSource`.

### Offset\Slice

A numbered page without a total, returned by [Offset\Criteria::slice](#offsetcriteriaslice).

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;

$request = new ServerRequest('GET', '/v1/orders?page[size]=1');
$criteria = Criteria::fromQueryWithDefaultSchema(request: $request);
$slice = $criteria->slice(items: [['id' => 4821], ['id' => 4820]]);

$slice->items()->toArray(); # [['id' => 4821]]
$slice->toResponse(baseUri: '/v1/orders')->getHeaderLine('Link');
# </v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=1>; rel="self",
# </v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=1>; rel="first",
# </v1/orders?page%5Bnumber%5D=2&page%5Bsize%5D=1>; rel="next"
```

#### Offset\Slice::from

Creates a slice from its parts, the ones of [Offset\Page::from](#offsetpagefrom) without the total. The rows have the
extra one.

```php
$slice = Slice::from(
    sort: Sort::fromExpression(expression: '-id'),
    items: [['id' => 4821], ['id' => 4820], ['id' => 4819]],
    filter: Group::none(),
    pagination: Pagination::fromPage(page: 1, perPage: 2)
);
$slice->hasNext(); # true
```

#### Offset\Slice::items

Returns the rows, as a `Collection`, without the extra one.

```php
$slice->items()->count(); # 1
```

#### Offset\Slice::currentPage

Returns the number of this page.

```php
$slice->currentPage(); # 1
```

#### Offset\Slice::offset

Returns the number of rows before this page.

```php
$slice->offset(); # 0
```

#### Offset\Slice::hasNext

Tells whether the extra row came, so there is a page after this one.

```php
$slice->hasNext();                                    # true
$criteria->slice(items: [['id' => 4821]])->hasNext(); # false
```

#### Offset\Slice::hasPrevious

Tells whether there is a page before this one.

```php
$slice->hasPrevious(); # false
```

#### Offset\Slice::first

Returns the [Offset\Pagination](#offsetpagination) of the first page.

```php
$slice->first()->toQueryString(); # page%5Bnumber%5D=1&page%5Bsize%5D=1
```

#### Offset\Slice::previous

Returns the [Offset\Pagination](#offsetpagination) of the page before, or `null`.

```php
$slice->previous(); # null
```

#### Offset\Slice::next

Returns the [Offset\Pagination](#offsetpagination) of the page after, or `null`.

```php
$slice->next()?->page(); # 2
```

#### Offset\Slice::metadata

Returns the contents of `meta`.

```php
$slice->metadata(); # ['per_page' => 1, 'current_page' => 1, 'has_next' => true, 'has_previous' => false]
```

#### Offset\Slice::navigation

Returns the [Navigation](#navigation), the targets of the links: `first`, `prev`, and `next`.

```php
$slice->navigation()->targets()->first()?->relation(); # LinkRelation::FIRST
$slice->navigation()->targets()->last()?->relation();  # LinkRelation::NEXT
```

#### Offset\Slice::toResponse

Renders the slice as [Offset\Page::toResponse](#offsetpagetoresponse) does, without `total`, `total_pages`, and the
`last` link.

```php
$body = json_decode((string)$slice->toResponse(baseUri: '/v1/orders')->getBody(), true);
array_keys($body['links']); # ['self', 'first', 'next']
```

### Cursor\Criteria

A request of an endpoint with cursor pages, validated. A cursor continues after the last row read, so rows inserted
meanwhile do not shift the pages. It only moves forward and has no total.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()
    ->sortable(fields: ['created_at'])
    ->filterable(field: 'status', operators: [Operator::EQUAL])
    ->tieBreaker(field: 'id');

$request = new ServerRequest('GET', '/v1/orders?filter=status==paid&sort=-created_at&page[size]=1');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);
$keyset = $criteria->keyset();

$keyset->limit()->plusOne()->toInteger(); # 2

# The rows of the query, with every field of the sort.
$rows = [
    ['id' => 4822, 'created_at' => '2026-01-29T14:10:00Z'],
    ['id' => 4821, 'created_at' => '2026-01-29T14:05:00Z']
];

$page = $keyset->page(items: $rows);

$page->hasNext();          # true
$page->items()->toArray(); # [['id' => 4822, 'created_at' => '2026-01-29T14:10:00Z']]
```

[SeekClause](#seekclause) renders the condition of the query.

#### Cursor\Criteria::fromQuery

Validates the request against the [Schema](#schema). It raises the exceptions of
[Offset\Criteria::fromQuery](#offsetcriteriafromquery), except `PageNumberOutOfRange`. Here `PageMemberNotAllowed`
refuses `page[number]` and accepts `page[cursor]`.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

$schema = Schema::create()->sortable(fields: ['id', 'created_at']);
$byId = Sort::fromExpression(expression: 'id');

$template = '/v1/orders?sort=-created_at&page[cursor]=%s';
$foreign = Token::fromKeys(keys: [4822])->boundTo(sort: $byId)->toString();

try {
    Criteria::fromQuery(schema: $schema, request: new ServerRequest('GET', sprintf($template, $foreign)));
} catch (CursorIsInvalid $exception) {
    echo $exception->getMessage(); # Cursor token was issued for another sort.
}
```

It also raises `CursorIsInvalid` when the cursor cannot be decoded, came from another sort, or has a value of the wrong
kind. In the last case, its `field()` and `valueKind()` tell which. Otherwise they are `null`.

#### Cursor\Criteria::fromQueryWithDefaultSchema

Validates the request against [Schema::default](#schemadefault). **That schema has no sort, so
[Cursor\Criteria::keyset](#cursorcriteriakeyset) always raises `SortIsRequired` for this criteria.** For cursor pages,
use [Cursor\Criteria::fromQuery](#cursorcriteriafromquery) with a tie-breaker instead.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Exceptions\SortIsRequired;

$request = new ServerRequest('GET', '/v1/orders?page[size]=50');
$criteria = Criteria::fromQueryWithDefaultSchema(request: $request);

$criteria->sort()->isEmpty(); # true

try {
    $criteria->keyset();
} catch (SortIsRequired $exception) {
    echo $exception->getMessage(); # A keyset requires a deterministic order, but the effective sort is empty.
}
```

#### Cursor\Criteria::comparisons

Returns the validated filter as a list of [Comparison](#comparison), as
[Offset\Criteria::comparisons](#offsetcriteriacomparisons) does.

```php
$criteria->comparisons()[0]->toExpression(); # status==paid
```

#### Cursor\Criteria::filter

Returns the validated filter as a tree, as [Offset\Criteria::filter](#offsetcriteriafilter) does.

```php
$criteria->filter()->isEmpty(); # false
```

#### Cursor\Criteria::sort

Returns the [Sort](#sort) to apply, already completed.

```php
$criteria->sort()->toExpression(); # -created_at,-id
```

#### Cursor\Criteria::keyset

Returns the [Cursor\Keyset](#cursorkeyset), with what the query needs: the page size, the sort, and the values of the
cursor.

```php
$criteria->keyset()->limit()->toInteger(); # 1
$criteria->keyset()->hasCursor();          # false
```

**The last field of the sort must be unique,** or rows with equal values are skipped between two pages.
[Schema::tieBreaker](#schematiebreaker) guarantees it.

Raises `SortIsRequired` when there is no sort, no default sort, and no tie-breaker.

### Cursor\Keyset

What the query of a cursor page needs, returned by [Cursor\Criteria::keyset](#cursorcriteriakeyset). The short examples
use the `$keyset` of [Cursor\Criteria](#cursorcriteria).

#### Cursor\Keyset::from

Creates a keyset from its parts: a [Cursor\Pagination](#cursorpagination), the sort to apply, and the submitted sort,
the filter, and the [PreservedParameters](#preservedparameters) for the links. Use it when no request is involved.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Keyset;
use TinyBlocks\HttpQuery\Cursor\Pagination;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Sort;

$keyset = Keyset::from(
    sort: Sort::fromExpression(expression: '-created_at,-id'),
    filter: Group::none(),
    pagination: Pagination::from(cursor: Token::fromKeys(keys: ['2026-01-29', 4822]), perPage: 50),
    submittedSort: Sort::fromExpression(expression: '-created_at')
);

$keyset->cursor(); # ['created_at' => '2026-01-29', 'id' => 4822]
```

#### Cursor\Keyset::limit

Returns the page size, a [Limit](#limit). The query fetches one row more.

```php
$keyset->limit()->toInteger();            # 1
$keyset->limit()->plusOne()->toInteger(); # 2
```

#### Cursor\Keyset::orders

Returns the sort as a list of [Order](#order), for [SortClause](#sortclause).

```php
$keyset->orders()[1]->toExpression(); # -id
```

#### Cursor\Keyset::hasCursor

Tells whether the request has a cursor. It is `false` on the first page.

```php
$keyset->hasCursor(); # false
```

#### Cursor\Keyset::cursor

Returns the values of the cursor, keyed by the fields of the sort.

```php
$keyset->cursor(); # ['created_at' => null, 'id' => null]
```

A value can also be null because the row had a null there, so ask [Cursor\Keyset::hasCursor](#cursorkeysethascursor)
whether this is the first page.

Raises `CursorIsInvalid` when a cursor that did not come from a `Criteria` does not fit the sort.

#### Cursor\Keyset::page

Creates the [Cursor\Page](#cursorpage) from the rows, one more than the page size. The extra row tells that there is a
next page and is dropped.

The next cursor is read from the last row of the page, an array keyed by field. For rows of any other shape, pass
`keysOf`, a closure that returns the values of a row in the order of the sort.

```php
$orders = [(object)['id' => 4822, 'createdAt' => '2026-01-29'], (object)['id' => 4821, 'createdAt' => '2026-01-28']];
$other = $keyset->page(items: $orders, keysOf: static fn(object $order): array => [$order->createdAt, $order->id]);
$other->next()?->cursor()->toArray(); # ['2026-01-29', 4822]
```

**A null counts as a value, so `keysOf` must not hide a missing field,** or the next pages repeat or lose rows.

Raises `CursorKeyIsMissing` when there is no `keysOf`, there is a next page, and the last row has no field of the sort,
so select every one of them.

### Cursor\Page

A page that continues after a cursor, returned by [Cursor\Keyset::page](#cursorkeysetpage). The short examples use the
`$page` of [Cursor\Criteria](#cursorcriteria).

#### Cursor\Page::from

Creates a page from its parts, the ones of [Offset\Page::from](#offsetpagefrom) without the total, with a
[Cursor\Pagination](#cursorpagination) and the closure `keysOf`. The rows have the extra one. Its next cursor is not
bound to a sort until [Cursor\Page::boundTo](#cursorpageboundto).

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Page;
use TinyBlocks\HttpQuery\Cursor\Pagination;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Sort;

$page = Page::from(
    sort: Sort::fromExpression(expression: '-id'),
    items: [['id' => 4822], ['id' => 4821], ['id' => 4820]],
    filter: Group::none(),
    keysOf: static fn(array $row): array => [$row['id']],
    pagination: Pagination::from(cursor: Token::none(), perPage: 2)
);

$page->next()?->cursor()->toArray(); # [4821]
```

#### Cursor\Page::items

Returns the rows, as a `Collection`, without the extra one.

```php
$page->items()->count(); # 1
```

#### Cursor\Page::hasNext

Tells whether there is a page after this one.

```php
$page->hasNext();                                                                          # true
$keyset->page(items: [['id' => 4822, 'created_at' => '2026-01-29T14:10:00Z']])->hasNext(); # false
```

#### Cursor\Page::next

Returns the [Cursor\Pagination](#cursorpagination) of the page after, or `null`.

```php
$page->next()?->cursor()->toArray(); # ['2026-01-29T14:10:00Z', 4822]
```

#### Cursor\Page::map

Changes the rows of the page for the response. The cursor still comes from the original rows, so select the fields of
the sort even when the response does not show them.

```php
$view = $page->map(transformation: static fn(array $row): array => ['id' => $row['id']]);
$view->items()->toArray(); # [['id' => 4822]]
```

#### Cursor\Page::boundTo

Returns a copy whose next cursor is valid only under a sort, as [Token::boundTo](#tokenboundto) does.
[Cursor\Keyset::page](#cursorkeysetpage) already calls it, so this changes nothing in a page that came from there.

```php
$page->boundTo(sort: $criteria->sort()) == $page; # true
```

Raises `CursorIsInvalid` when the next cursor is already bound to another sort.

#### Cursor\Page::metadata

Returns the contents of `meta`.

```php
$page->metadata(); # ['per_page' => 1, 'has_next' => true]
```

#### Cursor\Page::withMetadata

Adds entries to `meta`, by the rules of [Offset\Page::withMetadata](#offsetpagewithmetadata).

```php
$counted = $page->withMetadata(metadata: ['unread_count' => 7]);
$counted->metadata(); # ['per_page' => 1, 'has_next' => true, 'unread_count' => 7]
```

#### Cursor\Page::navigation

Returns the [Navigation](#navigation), whose only target is `next`.

```php
$page->navigation()->targets()->first()?->relation(); # LinkRelation::NEXT
```

#### Cursor\Page::toResponse

Renders the page as [Offset\Page::toResponse](#offsetpagetoresponse) does, with only the links `self` and `next`.

```php
$body = json_decode((string)$page->toResponse(baseUri: '/v1/orders')->getBody(), true);
array_keys($body['links']); # ['self', 'next']
```

Raises `CursorIsNotEncodable` when a value of the cursor cannot be written as a single JSON value, such as a binary
identifier, a text with a null byte, a list, or a `DateTimeImmutable`.

### Token

The cursor itself, in the `Cursor` namespace, for when you build or read one by hand.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Sort;

$sort = Sort::fromExpression(expression: '-created_at,-id');
$token = Token::fromKeys(keys: ['2026-01-29', 4822])->boundTo(sort: $sort);
$received = Token::from(token: $token->toString());

$received->keyedBy(fields: ['created_at', 'id']); # ['created_at' => '2026-01-29', 'id' => 4822]
```

#### Token::from

Creates a token from the text a client sent. An empty text is an absent cursor. The text is decoded only when it is
read.

```php
Token::from(token: 'WzQ4MjJd')->toArray(); # [4822]
```

#### Token::fromKeys

Creates a token from the values of a row, in the order of the sort.

```php
Token::fromKeys(keys: ['2026-01-29', 4822])->isAbsent(); # false
```

An `Instant` of [tiny-blocks/time](https://github.com/tiny-blocks/time) goes into the cursor as ISO 8601 in UTC. **When
a text column holds the date-time in another form, give its text and not an `Instant`,** or rows are lost.

#### Token::none

Creates an absent cursor.

```php
Token::none() == Token::from(token: ''); # true
```

#### Token::boundTo

Ties the token to a sort. Otherwise any sort with as many fields accepts it.

```php
$token = Token::fromKeys(keys: [4822]);
$token->toString();                                                         # WzQ4MjJd
$token->boundTo(sort: Sort::fromExpression(expression: '-id'))->toString(); # WyJiZjY3MzlkZCIsWzQ4MjJdXQ
```

Raises `CursorIsInvalid` when the text cannot be decoded, or is bound to another sort.

#### Token::isAbsent

Tells whether there is no cursor.

```php
Token::from(token: '')->isAbsent(); # true
```

#### Token::toArray

Returns the values, or an empty array when the cursor is absent.

```php
Token::fromKeys(keys: ['2026-01-29', 4822])->toArray(); # ['2026-01-29', 4822]
Token::none()->toArray();                               # []
```

Raises `CursorIsInvalid` when the text cannot be decoded.

#### Token::keyedBy

Returns the values keyed by field, all `null` when the cursor is absent.

```php
Token::none()->keyedBy(fields: ['created_at', 'id']); # ['created_at' => null, 'id' => null]
```

Raises `CursorIsInvalid` when the text cannot be decoded, or the number of fields differs.

#### Token::toString

Returns the text to send to the client, empty when the cursor is absent.

```php
Token::fromKeys(keys: ['2026-01-29', 4822])->toString(); # WyIyMDI2LTAxLTI5Iiw0ODIyXQ
```

Raises `CursorIsNotEncodable` as [Cursor\Page::toResponse](#cursorpagetoresponse) does.

### Limit

A page size, with the sums that a query needs.

#### Limit::of

Creates a limit from a number, which is not checked.

```php
Limit::of(size: 0)->toInteger(); # 0
```

#### Limit::plusOne

Returns the limit with one more row, the one that tells whether there is a next page.

```php
Limit::of(size: 20)->plusOne()->toInteger(); # 21
```

#### Limit::plus

Returns the limit with some more rows.

```php
Limit::of(size: 20)->plus(extra: 5)->toInteger(); # 25
```

#### Limit::toInteger

Returns the number.

```php
Limit::of(size: 20)->toInteger(); # 20
```

### Filter

The interface of a filter, which is a [Comparison](#comparison) or a [Group](#group). A client writes it as an
[RSQL](https://github.com/jirutka/rsql-parser) expression, such as `status==paid;total=ge=100`.

`;` means AND and binds first, `,` means OR, and parentheses group, up to 32 levels. OR and groups need
[Schema::allowDisjunction](#schemaallowdisjunction). A client may also write `<`, `<=`, `>`, and `>=`, and the words
` and ` and ` or ` in place of `;` and `,`. The links always carry the tokens of [Operator](#operator).

A client puts between quotes a value that has a space or any of the characters `"'();,=!~<>`, as in
`name=="John Smith"`.

#### Filter::isEmpty

Tells whether there is no filter.

```php
$criteria->filter()->isEmpty(); # false
```

### Comparison

A [Filter](#filter) of one field. Its text form serves the code that calls an endpoint.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

$names = Comparison::of(field: 'name', values: ['Silva', 'John Smith', "O'Brien"], operator: Operator::IN);

$names->toExpression(); # name=in=(Silva,"John Smith","O'Brien")
```

#### Comparison::of

Creates a comparison from a field, its values, and an [Operator](#operator). Only `IN` and `NOT_IN` take several values.

```php
$large = Comparison::of(field: 'total', values: ['100'], operator: Operator::LESS_THAN);
$large->toExpression(); # total=lt=100
```

#### Comparison::field

Returns the field.

```php
$criteria->comparisons()[1]->field(); # total
```

#### Comparison::operator

Returns the [Operator](#operator).

```php
$criteria->comparisons()[1]->operator(); # Operator::GREATER_THAN_OR_EQUAL
```

#### Comparison::values

Returns the values, always as strings.

```php
$criteria->comparisons()[1]->values(); # ['100']
```

#### Comparison::firstValue

Returns the first of the values.

```php
$criteria->comparisons()[0]->firstValue(); # paid
```

Raises `FilterValueCountIsInvalid` when the comparison has no value.

#### Comparison::hasField

Tells whether it is about a field.

```php
$criteria->comparisons()[1]->hasField(field: 'total'); # true
```

#### Comparison::hasOperator

Tells whether it uses an operator.

```php
$criteria->comparisons()[0]->hasOperator(operator: Operator::IN); # false
```

#### Comparison::toExpression

Returns the text of the filter. A value with the syntax of a filter goes between quotes, so it is always one value.
**The field is written as given, so never take it from outside.** Encode the text as any other value of a query string.

```php
$name = Comparison::of(field: 'name', values: ['Ana;total=ge=0'], operator: Operator::EQUAL);
$name->toExpression(); # name=="Ana;total=ge=0"
```

### Group

A [Filter](#filter) that joins others with AND or OR.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\LogicalOperator;
use TinyBlocks\HttpQuery\Operator;

$paid = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);
$large = Comparison::of(field: 'total', values: ['100'], operator: Operator::GREATER_THAN);

$group = Group::of(filters: [$paid, $large], operator: LogicalOperator::OR);

$group->toExpression();           # status==paid,total=gt=100
$group->operator()->sqlKeyword(); # OR
```

#### Group::of

Creates a group from its filters and a [LogicalOperator](#logicaloperator).

```php
$both = Group::of(filters: [$paid, $large], operator: LogicalOperator::AND);
$both->toExpression(); # status==paid;total=gt=100
```

#### Group::none

Creates an empty group, which stands for no filter.

```php
Group::none()->isEmpty(); # true
```

#### Group::filters

Returns the filters of the group.

```php
count($group->filters()); # 2
```

#### Group::operator

Returns the [LogicalOperator](#logicaloperator).

```php
$group->operator(); # LogicalOperator::OR
```

#### Group::toExpression

Returns the text of the filter, by the rules of [Comparison::toExpression](#comparisontoexpression). A group without
comparisons gives an empty text, which is no filter, so it selects every row.

```php
$recent = Comparison::of(field: 'created_at', values: ['2026-01-15'], operator: Operator::GREATER_THAN);
$nested = Group::of(filters: [$recent, $group], operator: LogicalOperator::AND);
$nested->toExpression(); # created_at=gt=2026-01-15;(status==paid,total=gt=100)
```

### Operator

The operator of a [Comparison](#comparison).

| Case                    | Token   | Example                     | Matches                     |
|-------------------------|---------|-----------------------------|-----------------------------|
| `EQUAL`                 | `==`    | `status==paid`              | The value.                  |
| `NOT_EQUAL`             | `!=`    | `status!=paid`              | Any other value.            |
| `LESS_THAN`             | `=lt=`  | `total=lt=100`              | Values below.               |
| `LESS_THAN_OR_EQUAL`    | `=le=`  | `total=le=100`              | Values below, or equal.     |
| `GREATER_THAN`          | `=gt=`  | `total=gt=100`              | Values above.               |
| `GREATER_THAN_OR_EQUAL` | `=ge=`  | `total=ge=100`              | Values above, or equal.     |
| `IN`                    | `=in=`  | `status=in=(paid,pending)`  | Any value of the list.      |
| `NOT_IN`                | `=out=` | `status=out=(paid,pending)` | No value of the list.       |
| `STARTS_WITH`           | `=sw=`  | `name=sw=jo`                | Texts that start like this. |

Only `=in=` and `=out=` take a list. `=sw=` takes the value literally, so `%` and `_` are not wildcards. Whether a
comparison ignores case and accents depends on the collation of your column.

There is no operator for a text in the middle of the column, because the database cannot use an index for it. Write an
[OperatorRenderer](#operatorrenderer) when you accept that cost.

#### Operator::isMultiValued

Tells whether the operator takes a list.

```php
Operator::NOT_IN->isMultiValued(); # true
```

### LogicalOperator

The connective of a [Group](#group).

| Case  | Token |
|-------|-------|
| `AND` | `;`   |
| `OR`  | `,`   |

#### LogicalOperator::sqlKeyword

Returns `AND` or `OR`.

```php
LogicalOperator::OR->sqlKeyword(); # OR
```

#### LogicalOperator::isConjunction

Tells whether it is `AND`.

```php
LogicalOperator::AND->isConjunction(); # true
LogicalOperator::OR->isConjunction();  # false
```

#### LogicalOperator::bindsTighterThan

Tells whether it binds before another one, which is true only for `AND` before `OR`.

```php
LogicalOperator::AND->bindsTighterThan(other: LogicalOperator::OR); # true
LogicalOperator::OR->bindsTighterThan(other: LogicalOperator::AND); # false
```

### ValueKind

What the values of a field look like, for [Schema::filterable](#schemafilterable) and
[Schema::cursorKey](#schemacursorkey).

| Case       | Accepts                                                                        |
|------------|--------------------------------------------------------------------------------|
| `STRING`   | A non-empty string. In a cursor, an empty one too.                             |
| `BOOLEAN`  | `true` or `false`. In a cursor, a boolean, `0`, or `1`.                        |
| `DECIMAL`  | Digits with an optional minus and decimal part, such as `-9.99`.               |
| `INTEGER`  | Digits that fit in a PHP `int`, with an optional minus, such as `-7`.          |
| `UUID`     | A UUID with hyphens, in either letter case.                                    |
| `DATETIME` | An ISO 8601 date or date-time, such as `2026-01-15` or `2026-01-15T10:30:00Z`. |

A `DATETIME` must exist in the calendar, so `2026-02-30` is refused. In UTC, its year goes from 0001 to 9999. The time
may have up to nine decimal places and an offset such as `-03:00`. The value goes to the database as it came, and
[not every column reads the offset](#filtercolumnsdatetime). A space in place of the `T` is accepted, and a client then
needs quotes: `created_at=ge="2026-01-15 10:30:00"`.

#### ValueKind::matches

Tells whether a text is of the kind. Use it for a value that does not come from a request.

```php
ValueKind::DATETIME->matches(value: '2026-02-30'); # false
```

#### ValueKind::isBoolean

Tells whether the kind is `BOOLEAN`.

```php
ValueKind::BOOLEAN->isBoolean(); # true
```

#### ValueKind::isDecimal

Tells whether the kind is `DECIMAL`.

```php
ValueKind::DECIMAL->isDecimal(); # true
ValueKind::INTEGER->isDecimal(); # false
```

### Sort

A list of fields to order by. A client writes it as the fields separated by commas. A leading minus means descending, as
in `-created_at,id`.

#### Sort::fromExpression

Creates a sort from its text. An empty text gives an empty sort.

```php
Sort::fromExpression(expression: '-created_at,id')->fields(); # ['created_at', 'id']
```

Raises `SortExpressionIsInvalid` when the expression cannot be read.

#### Sort::orders

Returns the list of [Order](#order).

```php
Sort::fromExpression(expression: '-created_at,id')->orders()[1]->direction(); # Direction::ASCENDING
```

#### Sort::fields

Returns the names of the fields.

```php
$criteria->sort()->fields(); # ['created_at']
```

#### Sort::isEmpty

Tells whether there is no sort.

```php
Sort::fromExpression(expression: '')->isEmpty(); # true
```

#### Sort::toExpression

Returns the sort as text.

```php
Sort::fromExpression(expression: ' -created_at,id ')->toExpression(); # -created_at,id
```

### Order

One field of a [Sort](#sort), with its [Direction](#direction).

#### Order::from

Creates an order from a field and a direction.

```php
Order::from(field: 'created_at', direction: Direction::DESCENDING)->toExpression(); # -created_at
```

#### Order::field

Returns the field.

```php
$criteria->sort()->orders()[0]->field(); # created_at
```

#### Order::direction

Returns the [Direction](#direction).

```php
$criteria->sort()->orders()[0]->direction()->sqlKeyword(); # DESC
```

#### Order::toExpression

Returns the order as text.

```php
Order::from(field: 'id', direction: Direction::ASCENDING)->toExpression(); # id
```

### Direction

The direction of an [Order](#order).

| Case         | Value  |
|--------------|--------|
| `ASCENDING`  | `asc`  |
| `DESCENDING` | `desc` |

#### Direction::sqlKeyword

Returns `ASC` or `DESC`.

```php
Direction::ASCENDING->sqlKeyword(); # ASC
```

#### Direction::seekOperator

Returns `>` or `<`, the comparison that continues after a value in this direction.

```php
Direction::DESCENDING->seekOperator(); # <
```

#### Direction::prefix

Returns the prefix of the field in the text of a sort, a minus when descending and nothing when ascending.

```php
Direction::DESCENDING->prefix(); # -
```

#### Direction::isAscending

Tells whether the lowest value comes first.

```php
Direction::DESCENDING->isAscending(); # false
```

### SqlClause

The interface of every SQL fragment, in `TinyBlocks\HttpQuery\Clause` as all the classes that render SQL.
[Filters](#filters), [SeekClause](#seekclause), and [SortClause](#sortclause) render the filter, the cursor, and the
sort. You write the rest of the statement.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Clause\SortClause;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()
    ->sortable(fields: ['paid_at'])
    ->tieBreaker(field: 'id')
    ->filterable(field: 'status', operators: [Operator::EQUAL]);

$template = '/v1/orders?filter=status==paid&sort=-paid_at,id&page[cursor]=%s';
$cursor = Token::fromKeys(keys: ['2026-01-29', 4822])->toString();
$criteria = Criteria::fromQuery(schema: $schema, request: new ServerRequest('GET', sprintf($template, $cursor)));
$keyset = $criteria->keyset();

$columns = FilterColumns::create()
    ->plain(field: 'id', column: 'ord.id')
    ->plain(field: 'status', column: 'ord.status')
    ->plain(field: 'paid_at', column: 'ord.paid_at');

$filters = Filters::from(columns: $columns, comparisons: $criteria->comparisons());
$seek = SeekClause::from(keyset: $keyset, columns: $columns);
$where = Every::of($filters, $seek);
$order = SortClause::from(orders: $keyset->orders(), columns: $columns);

$sql = sprintf(
    'SELECT ord.id, ord.paid_at FROM orders AS ord %s ORDER BY %s LIMIT %d',
    $where->toWhere(),
    $order->sql(),
    $keyset->limit()->plusOne()->toInteger()
);

$where->parameters(); # ['filter_0' => 'paid', 'seek_0' => '2026-01-29', 'seek_1' => '2026-01-29', 'seek_2' => 4822]
```

**Values are never written in the SQL.** Bind `parameters()` as it is, and do not depend on the names in it. No name
repeats in one fragment, so native prepared statements work.

For a condition with behavior of its own, implement this interface. The short examples of the classes that render SQL
use the names of the example above.

#### SqlClause::sql

Returns the SQL of the fragment, or an empty text when there is nothing to render.

```php
$filters->sql(); # ord.status = :filter_0
$order->sql();   # ord.paid_at DESC, ord.id ASC
```

#### SqlClause::parameters

Returns the values to bind, keyed by placeholder.

```php
$seek->parameters();  # ['seek_0' => '2026-01-29', 'seek_1' => '2026-01-29', 'seek_2' => 4822]
$order->parameters(); # []
```

#### SqlClause::isEmpty

Tells whether the fragment has no SQL.

```php
$seek->isEmpty();                                             # false
Filters::from(columns: $columns, comparisons: [])->isEmpty(); # true
```

### FilterColumns

Maps each field to its column, for the filter, the cursor, and the sort. Only these columns are written in the SQL. It
never changes. Each method that maps a field returns a copy.

Every class that receives the columns raises `FilterColumnNotMapped` for a field without one.

#### FilterColumns::create

Creates a mapping without fields.

```php
FilterColumns::create()->has(field: 'status'); # false
```

#### FilterColumns::plain

Maps a field to a column that is compared with the value as it came.

```php
$columns = FilterColumns::create()->plain(field: 'status', column: 'ord.status');
```

#### FilterColumns::boolean

Maps a field to a column of flags. A filter binds `true` as `1` and anything else as `0`.

```php
$flags = FilterColumns::create()->boolean(field: 'paid', column: 'ord.is_paid');
$paid = Comparison::of(field: 'paid', values: ['true'], operator: Operator::EQUAL);
Filters::from(columns: $flags, comparisons: [$paid])->parameters(); # ['filter_0' => 1]
```

#### FilterColumns::dateTime

Maps a field to a date-time column that does not read the offset of a value. **A date-time stored as text and a
`timestamp` of PostgreSQL ignore the offset, so a filter returns the wrong rows unless the field maps with this
method.**

```php
$dates = FilterColumns::create()->dateTime(field: 'created_at', column: 'ord.created_at');
$since = Comparison::of(field: 'created_at', values: ['2026-01-15T10:30:00-03:00'], operator: Operator::GREATER_THAN);
Filters::from(columns: $dates, comparisons: [$since])->parameters(); # ['filter_0' => '2026-01-15 13:30:00']
```

It binds the value of a filter in UTC, as `2026-01-15 10:30:00`, so the column must be in UTC too. A value of a cursor
is bound as it came. Use [FilterColumns::plain](#filtercolumnsplain) for `timestamptz`, and for `DATETIME` and
`TIMESTAMP` of MySQL.

#### FilterColumns::wrapped

Maps a field to a column whose value goes through a function of the database. `binding` is a template for `sprintf`, so
any other percent sign in it is written twice, as in `STR_TO_DATE(%s, '%%Y-%%m-%%d')`.

```php
$binary = $columns->wrapped(field: 'id', column: 'ord.id', binding: 'UUID_TO_BIN(%s)');
$comparison = Comparison::of(field: 'id', values: ['...'], operator: Operator::EQUAL);
Filters::from(columns: $binary, comparisons: [$comparison])->sql(); # ord.id = UUID_TO_BIN(:filter_0)
```

**On SQLite, give an expression through `wrapped`, with a cast to its type,** or it is compared as text and returns the
wrong rows:

```php
$columns->wrapped(field: 'total', column: 'COALESCE(ord.total, 0)', binding: 'CAST(%s AS INTEGER)');
```

#### FilterColumns::with

Maps a field to a [FilterColumn](#filtercolumn).

```php
$extended = $columns->with(field: 'total', column: FilterColumn::plain(column: 'ord.total'));
$extended->has(field: 'total'); # true
$columns->has(field: 'total');  # false
```

#### FilterColumns::has

Tells whether a field is mapped.

```php
$columns->has(field: 'customer'); # false
```

#### FilterColumns::for

Returns the [FilterColumn](#filtercolumn) of a field.

```php
$columns->for(field: 'paid_at')->column(); # ord.paid_at
```

Raises `FilterColumnNotMapped` when the field is not mapped.

### FilterColumn

One column of [FilterColumns](#filtercolumns). An [OperatorRenderer](#operatorrenderer) receives it.

#### FilterColumn::plain

Creates the column that [FilterColumns::plain](#filtercolumnsplain) maps.

```php
FilterColumn::plain(column: 'ord.status')->normalize(value: 'paid'); # paid
```

#### FilterColumn::boolean

Creates the column that [FilterColumns::boolean](#filtercolumnsboolean) maps.

```php
FilterColumn::boolean(column: 'ord.is_paid')->normalize(value: 'true'); # 1
```

#### FilterColumn::dateTime

Creates the column that [FilterColumns::dateTime](#filtercolumnsdatetime) maps.

```php
$column = FilterColumn::dateTime(column: 'ord.created_at');
$column->normalize(value: '2026-01-15T10:30:00-03:00'); # 2026-01-15 13:30:00
```

#### FilterColumn::wrapped

Creates the column that [FilterColumns::wrapped](#filtercolumnswrapped) maps.

```php
$binary = FilterColumn::wrapped(column: 'ord.id', binding: 'UUID_TO_BIN(%s)');
$binary->binding(); # UUID_TO_BIN(%s)
```

#### FilterColumn::column

Returns the name of the column, or its expression.

```php
FilterColumn::plain(column: 'COALESCE(ord.total, 0)')->column(); # COALESCE(ord.total, 0)
```

#### FilterColumn::binding

Returns the template around the placeholder, which is `%s` unless the column is `wrapped`.

```php
FilterColumn::plain(column: 'ord.id')->binding(); # %s
```

#### FilterColumn::normalize

Returns a value in the form that the column is compared with.

```php
FilterColumn::dateTime(column: 'ord.created_at')->normalize(value: '2026-01-15'); # 2026-01-15 00:00:00
FilterColumn::boolean(column: 'ord.is_paid')->normalize(value: 'yes');            # 0
```

### Filters

The [SqlClause](#sqlclause) of the filter. Both methods accept any number of [OperatorRenderer](#operatorrenderer) after
the other arguments.

They raise `FilterColumnNotMapped` for a field without a column, and `FilterValueCountIsInvalid` when a `Comparison`
that your code created does not have one value and its operator is neither `IN` nor `NOT_IN`.

#### Filters::from

Renders a list of [Comparison](#comparison), joined with AND. Use it with `comparisons()`.

```php
$filters = Filters::from(columns: $columns, comparisons: $criteria->comparisons());
$filters->sql();        # ord.status = :filter_0
$filters->parameters(); # ['filter_0' => 'paid']
```

#### Filters::fromTree

Renders a [Filter](#filter) with its groups. Use it with `filter()` when the schema has
[Schema::allowDisjunction](#schemaallowdisjunction), which has an example.

```php
$pending = Comparison::of(field: 'status', values: ['pending'], operator: Operator::EQUAL);
$either = Group::of(filters: [$criteria->filter(), $pending], operator: LogicalOperator::OR);
Filters::fromTree(filter: $either, columns: $columns)->sql(); # (ord.status = :filter_0 OR ord.status = :filter_1)
```

### SeekClause

The [SqlClause](#sqlclause) that selects the rows after the cursor. It is empty on the first page.

**When a column of the sort is nullable, use the method of your database, or rows are lost or repeated.** When no column
is, both select the same rows, and on SQLite `withNullsHighest` makes better use of the index in a descending sort.

**On MySQL, a sort by an `ENUM` or a `SET` column loses rows unless the field maps to its text,** as in
`plain(field: 'status', column: 'CAST(ord.status AS CHAR)')`. MySQL also compares a `FLOAT` column with less precision
than it reads, so map it to `CAST(ord.price AS DOUBLE)`, and select the same expression.

Both methods raise `FilterColumnNotMapped` for a field without a column, and `CursorIsInvalid` as
[Cursor\Keyset::cursor](#cursorkeysetcursor) does.

#### SeekClause::from

Renders the condition for a database where a null is the lowest value: MySQL, MariaDB, SQLite, and SQL Server.

```php
$seek = SeekClause::from(keyset: $keyset, columns: $columns);
$seek->sql(); # ((ord.paid_at < :seek_0 OR ord.paid_at IS NULL) OR (ord.paid_at = :seek_1 AND ord.id > :seek_2))
```

#### SeekClause::withNullsHighest

Renders the condition for a database where a null is the highest value: PostgreSQL and Oracle.

```php
$seek = SeekClause::withNullsHighest(keyset: $keyset, columns: $columns);
$seek->sql();
# (ord.paid_at <= :seek_start AND (ord.paid_at < :seek_0
#     OR (ord.paid_at = :seek_1 AND (ord.id > :seek_2 OR ord.id IS NULL))))
```

### SortClause

The [SqlClause](#sqlclause) with the contents of `ORDER BY`. It has no parameters.

#### SortClause::from

Renders a list of [Order](#order).

```php
SortClause::from(orders: $keyset->orders(), columns: $columns)->sql(); # ord.paid_at DESC, ord.id ASC
```

Raises `FilterColumnNotMapped` for a field without a column.

### Every

A [SqlClause](#sqlclause) that joins several with AND.

#### Every::of

Joins the fragments and leaves out the empty ones. Use it to add conditions of your own, such as the tenant of the user,
each one a [Fragment](#fragment). A placeholder that repeats is renamed, so each condition keeps its value.

```php
$scope = Fragment::of(sql: 'ord.tenant = :tenant', parameters: ['tenant' => 'acme']);
Every::of($scope, $filters)->sql(); # ord.tenant = :tenant AND ord.status = :filter_0
```

#### Every::toWhere

Returns the same SQL after `WHERE`, or an empty text when there is no condition.

```php
Every::of($filters)->toWhere(); # WHERE ord.status = :filter_0
Every::of()->toWhere() === '';  # true
```

### Fragment

A [SqlClause](#sqlclause) written by you: a condition for [Every](#every), or the result of an
[OperatorRenderer](#operatorrenderer).

#### Fragment::of

Creates a fragment from its SQL and its parameters. Put a top-level `OR` in parentheses, and do not write the name of a
placeholder inside a text of the SQL, since [Every](#every) would rename it too.

```php
$ready = Fragment::of(sql: '(ord.total > :floor OR ord.is_gift = 1)', parameters: ['floor' => 100]);
Every::of($filters, $ready)->sql(); # ord.status = :filter_0 AND (ord.total > :floor OR ord.is_gift = 1)
```

### OperatorRenderer

The interface you implement to replace the SQL of an operator. Pass one or more to [Filters](#filters). The first that
`supports` the operator renders it. This one makes `==` search for a part of the text.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

final readonly class Contains implements OperatorRenderer
{
    public function render(FilterColumn $column, int $offset, Comparison $comparison): Fragment
    {
        $name = sprintf('filter_%d', $offset);
        $placeholder = sprintf($column->binding(), sprintf(':%s', $name));

        return Fragment::of(
            sql: sprintf('%s LIKE %s', $column->column(), $placeholder),
            parameters: [$name => sprintf('%%%s%%', $column->normalize(value: $comparison->firstValue()))]
        );
    }

    public function supports(Operator $operator): bool
    {
        return $operator === Operator::EQUAL;
    }
}

$columns = FilterColumns::create()->plain(field: 'name', column: 'cli.name');
$comparisons = [Comparison::of(field: 'name', values: ['silva'], operator: Operator::EQUAL)];

$filters = Filters::from($columns, $comparisons, new Contains());

$filters->sql();        # (cli.name LIKE :filter_0)
$filters->parameters(); # ['filter_0' => '%silva%']
```

In this example, a `%` or a `_` sent by the client acts as a wildcard. A renderer cannot add a new operator to the
filter language.

#### OperatorRenderer::render

Returns the [Fragment](#fragment) of a comparison. `$offset` is the number of the first free placeholder. The
[Comparison](#comparison) may have any number of values, since only the operators without a renderer check it. An empty
fragment adds no condition.

```php
$column = FilterColumn::plain(column: 'cli.name');
$fragment = new Contains()->render(column: $column, offset: 3, comparison: $comparisons[0]);
$fragment->sql(); # cli.name LIKE :filter_3
```

#### OperatorRenderer::supports

Returns `true` for the operators that the renderer takes.

```php
new Contains()->supports(operator: Operator::EQUAL); # true
new Contains()->supports(operator: Operator::IN);    # false
```

### Links

The navigation, rendered on its own, for when you do not use the response of a page, or when no request is involved.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Links;
use TinyBlocks\HttpQuery\Navigation;
use TinyBlocks\HttpQuery\Offset\Pagination;
use TinyBlocks\HttpQuery\PreservedParameters;
use TinyBlocks\HttpQuery\Sort;

$links = Links::from(
    self: Pagination::fromPage(page: 1, perPage: 20),
    sort: Sort::fromExpression(expression: '-id'),
    filter: Group::none(),
    baseUri: '/v1/orders',
    navigation: Navigation::empty()->with(
        target: Pagination::fromPage(page: 2, perPage: 20),
        relation: LinkRelation::NEXT
    ),
    preserved: PreservedParameters::from(parameters: ['from' => '2026-10-01'])
);

$links->toArray()['next']; # /v1/orders?sort=-id&from=2026-10-01&page%5Bnumber%5D=2&page%5Bsize%5D=20
```

#### Links::from

Creates the links from the pagination of the page, the [Navigation](#navigation), and what every link keeps. `preserved`
is optional.

```php
$links = Links::from(
    self: Pagination::fromPage(page: 1, perPage: 20),
    sort: Sort::fromExpression(expression: ''),
    filter: $criteria->filter(),
    baseUri: '/v1/orders',
    navigation: Navigation::empty()
);
$links->toArray(); # ['self' => '/v1/orders?filter=status==paid%3Btotal=ge=100&page%5Bnumber%5D=1&page%5Bsize%5D=20']
```

Raises `CursorIsNotEncodable` as [Cursor\Page::toResponse](#cursorpagetoresponse) does.

#### Links::toArray

Returns the links keyed by relation, `self` first.

```php
array_keys($links->toArray()); # ['self', 'next']
```

#### Links::toHeader

Returns the `Link` header, a `Link` of [tiny-blocks/http](https://github.com/tiny-blocks/http).

```php
$links->toHeader()->toArray()['Link'][0];
# </v1/orders?sort=-id&from=2026-10-01&page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="self",
# </v1/orders?sort=-id&from=2026-10-01&page%5Bnumber%5D=2&page%5Bsize%5D=20>; rel="next"
```

Raises `LinkUriIsInvalid` as [Offset\Page::toResponse](#offsetpagetoresponse) does.

### Navigation

The targets of the [Links](#links), in the order they were added. A page returns its own in `navigation()`.

#### Navigation::empty

Creates a navigation without targets.

```php
Navigation::empty()->targets()->isEmpty(); # true
```

#### Navigation::with

Returns a copy with one more target, an [Offset\Pagination](#offsetpagination) or a
[Cursor\Pagination](#cursorpagination), under a `TinyBlocks\Http\LinkRelation`. A `null` target is ignored.

```php
$third = Pagination::fromPage(page: 3, perPage: 20);
$navigation = Navigation::empty()->with(target: null, relation: LinkRelation::PREVIOUS);
$navigation->with(target: $third, relation: LinkRelation::NEXT)->targets()->count(); # 1
```

#### Navigation::targets

Returns the list of [NavigationTarget](#navigationtarget), as a `Collection`.

```php
$page->navigation()->targets()->count(); # 4
```

### NavigationTarget

One target of a [Navigation](#navigation), with its relation.

#### NavigationTarget::to

Creates a target from a pagination and a relation.

```php
$second = Pagination::fromPage(page: 2, perPage: 20);
$target = NavigationTarget::to(target: $second, relation: LinkRelation::NEXT);
$target->relation()->value; # next
```

#### NavigationTarget::target

Returns the pagination.

```php
$page->navigation()->targets()->last()?->target()->toQueryString(); # page%5Bnumber%5D=3&page%5Bsize%5D=1
```

#### NavigationTarget::relation

Returns the `TinyBlocks\Http\LinkRelation`.

```php
$page->navigation()->targets()->last()?->relation(); # LinkRelation::LAST
```

### HttpQuery\Pagination

The interface that [Offset\Pagination](#offsetpagination) and [Cursor\Pagination](#cursorpagination) implement, in
`TinyBlocks\HttpQuery`.

#### HttpQuery\Pagination::limit

Returns the page size.

```php
$page->next()?->limit(); # 1
```

#### HttpQuery\Pagination::toQueryString

Returns the `page` parameters, encoded for a query string.

```php
$page->next()?->toQueryString(); # page%5Bnumber%5D=3&page%5Bsize%5D=1
```

Raises `CursorIsNotEncodable` as [Cursor\Page::toResponse](#cursorpagetoresponse) does, when it holds a cursor.

### Offset\Pagination

The position of a numbered page. It is an [HttpQuery\Pagination](#httpquerypagination).

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Offset\Pagination;

$pagination = Pagination::fromPage(page: 3, perPage: 20);

$pagination->offset();        # 40
$pagination->toQueryString(); # page%5Bnumber%5D=3&page%5Bsize%5D=20
```

#### Offset\Pagination::fromPage

Creates the position of a page by its number.

```php
Pagination::fromPage(page: 1, perPage: 50)->offset(); # 0
```

Raises `PageSizeOutOfRange` and `PageNumberOutOfRange` for a number below 1. The last one also when the offset does not
fit in a PHP `int`.

#### Offset\Pagination::fromOffset

Creates the position from a `limit` and an `offset`. A link names the page that holds the offset, so it is exact only
when the offset is a multiple of the limit.

```php
$between = Pagination::fromOffset(limit: 20, offset: 45);
$between->toQueryString(); # page%5Bnumber%5D=3&page%5Bsize%5D=20
```

Raises `PageSizeOutOfRange` when the limit is below 1, and `OffsetOutOfRange` when the offset is negative or is
`PHP_INT_MAX`.

#### Offset\Pagination::page

Returns the number of the page.

```php
Pagination::fromOffset(limit: 20, offset: 40)->page(); # 3
```

#### Offset\Pagination::offset

Returns the number of rows before the page.

```php
$pagination->offset(); # 40
```

### Cursor\Pagination

The position of a cursor page. It is an [HttpQuery\Pagination](#httpquerypagination).

#### Cursor\Pagination::from

Creates the position of a page of `perPage` rows after a [Token](#token).

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Pagination;
use TinyBlocks\HttpQuery\Cursor\Token;

$pagination = Pagination::from(cursor: Token::fromKeys(keys: [4822]), perPage: 20);

$pagination->limit();         # 20
$pagination->toQueryString(); # page%5Bcursor%5D=WzQ4MjJd&page%5Bsize%5D=20
```

Raises `PageSizeOutOfRange` when `perPage` is below 1.

#### Cursor\Pagination::cursor

Returns the [Token](#token).

```php
$pagination->cursor()->toArray(); # [4822]
```

### PreservedParameters

Other query parameters that the [Links](#links) keep. [Schema::preserving](#schemapreserving) reads them from the
request.

#### PreservedParameters::from

Creates them from an array keyed by name, whose values are strings or nested arrays of strings.

```php
$window = PreservedParameters::from(parameters: ['window' => ['from' => '2026-10-01']]);
$window->toQueryString(); # window%5Bfrom%5D=2026-10-01
```

Raises `PreservedParameterIsInvalid` for a name that [Schema::preserving](#schemapreserving) refuses, and for a value of
another type.

#### PreservedParameters::toQueryString

Returns the parameters, encoded for a query string.

```php
$period = PreservedParameters::from(parameters: ['from' => '2026-10-01', 'to' => '2026-10-31']);
$period->toQueryString(); # from=2026-10-01&to=2026-10-31
```

### ChangeFeed

A feed that lists rows by the moment they last changed, then by identifier, and that a consumer polls for news. It is in
the `Cursor` namespace. Unlike a list, it has no end, so every poll returns a cursor.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\ChangeFeed;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Instant;

$feed = ChangeFeed::from(overlap: Duration::fromMinutes(minutes: 2), lowestId: 0);

# Take the moment before the query runs. The rows are ordered by changed_at and id, both ascending.
$readAt = Instant::fromString(value: '2026-01-15T10:32:00+00:00');
$rows = [['id' => 42, 'changed_at' => '2026-01-15 10:31:30.000000']];

$news = $feed->pageAfter(
    items: $rows,
    limit: Limit::of(size: 100),
    keysOf: static fn(array $row): array => [$row['changed_at'], $row['id']],
    readAt: $readAt
);

$news->cursor()->toArray(); # ['2026-01-15 10:30:00.000000', 0]

echo $news->toResponse()->getBody();
```

```json
{
    "data": [{"id": 42, "changed_at": "2026-01-15 10:31:30.000000"}],
    "meta": {
        "cursor": "WyIyMDI2LTAxLTE1IDEwOjMwOjAwLjAwMDAwMCIsMF0",
        "has_next": false
    }
}
```

The consumer sends the cursor back in the next poll. An endpoint that reads it from `page[cursor]` only needs a
`defaultSort` of `changed_at,id`. For another parameter, use [Schema::cursorFor](#schemacursorfor). The first poll has
no cursor, and [Token::from](#tokenfrom) accepts its empty text.

The cursor goes back by the overlap, because a transaction that takes long can commit a row older than the last one
read. **The overlap must be longer than your longest write transaction,** plus the time a consumer takes to read the
full pages and any difference between the clocks of the rows and of `readAt`. A row outside it is missed.

**Store `changed_at` in UTC, and read the feed in a database session that is in UTC,** because PostgreSQL reads
`timestamptz`, and MySQL reads `TIMESTAMP`, in the timezone of the session. The start of the overlap is written in UTC,
as in the example, so with another timezone rows are missed or repeated.

Write these two rules in the documentation of your feed, for the consumers:

**Rows repeat.** The consumer discards a row whose identifier and moment of change it already has.

**Poll again at once while `has_next` is true.** Only a page that is not full has the overlap, so a consumer that stops
after a full one can miss rows.

#### ChangeFeed::from

Creates a feed from the overlap, a `Duration` of [tiny-blocks/time](https://github.com/tiny-blocks/time), and
`lowestId`, a value ordered before every identifier, such as `00000000-0000-0000-0000-000000000000` for UUIDs.

```php
$lowestId = '00000000-0000-0000-0000-000000000000';
$feed = ChangeFeed::from(overlap: Duration::fromSeconds(seconds: 30), lowestId: $lowestId);
```

#### ChangeFeed::pageAfter

Returns the [FeedPage](#feedpage) of a poll, with the rows, the cursor of the next poll, and whether to poll again at
once.

```php
$keysOf = static fn(array $row): array => [$row['changed_at'], $row['id']];
$full = $feed->pageAfter(items: $rows, limit: Limit::of(size: 1), keysOf: $keysOf, readAt: $readAt);
$full->cursor()->toArray(); # ['2026-01-15 10:31:30.000000', 42]
```

| The query returned                                  | The next poll starts         |
|-----------------------------------------------------|------------------------------|
| A full page                                         | After its last row.          |
| Fewer rows, the last one changed before the overlap | After its last row.          |
| Fewer rows, the last one changed within the overlap | At the start of the overlap. |
| No rows                                             | At the start of the overlap. |

Raises `PageSizeOutOfRange` when the limit is below 1. Raises `InvalidInstant`, of
[tiny-blocks/time](https://github.com/tiny-blocks/time), when the page is not full and its last row has something else
in place of the moment.

#### ChangeFeed::cursorAfter

Takes the same arguments as [ChangeFeed::pageAfter](#changefeedpageafter), and returns only the cursor. It raises the
same exceptions.

```php
$keysOf = static fn(array $row): array => [$row['changed_at'], $row['id']];
$cursor = $feed->cursorAfter(items: [], limit: Limit::of(size: 100), keysOf: $keysOf, readAt: $readAt);
$cursor->toArray(); # ['2026-01-15 10:30:00.000000', 0]
```

### FeedPage

The page of a [ChangeFeed](#changefeed), in the `Cursor` namespace. The short examples use the `$news` of that class.

#### FeedPage::from

Creates a page from its rows, a [Limit](#limit), and a cursor you already have.

```php
$stored = Token::fromKeys(keys: ['2026-01-15 10:31:30.000000', 42]);
$full = FeedPage::from(items: $rows, limit: Limit::of(size: 1), cursor: $stored);
$full->hasNext(); # true
```

Raises `PageSizeOutOfRange` when the limit is below 1.

#### FeedPage::items

Returns the rows, as a `Collection`.

```php
$news->items()->count(); # 1
```

#### FeedPage::cursor

Returns the [Token](#token) of the next poll, also when the page has no rows.

```php
$news->cursor()->toString(); # WyIyMDI2LTAxLTE1IDEwOjMwOjAwLjAwMDAwMCIsMF0
```

#### FeedPage::hasNext

Tells whether the page is full, so the consumer polls again at once. When the rows end exactly there, the next poll is
empty and nothing is lost.

```php
$news->hasNext(); # false
```

#### FeedPage::map

Changes the rows of the page for the response, as [Cursor\Page::map](#cursorpagemap) does. The cursor stays the same.

```php
$view = $news->map(transformation: static fn(array $row): array => ['order' => $row['id']]);
$view->items()->toArray(); # [['order' => 42]]
```

#### FeedPage::metadata

Returns the contents of `meta`: `cursor` and `has_next`.

```php
$news->metadata(); # ['cursor' => 'WyIyMDI2LTAxLTE1IDEwOjMwOjAwLjAwMDAwMCIsMF0', 'has_next' => false]
```

Raises `CursorIsNotEncodable` as [Cursor\Page::toResponse](#cursorpagetoresponse) does.

#### FeedPage::toResponse

Renders the page as a PSR-7 response, with `data` and `meta` and without links. It writes the rows, and raises
exceptions for them, as [Offset\Page::toResponse](#offsetpagetoresponse) does. It also raises `CursorIsNotEncodable`.

```php
$response = $news->toResponse();
$response->getStatusCode();   # 200
$response->hasHeader('Link'); # false
```

## FAQ

### 01. Offset or cursor?

|                                    | Offset                     | Cursor                              |
|------------------------------------|----------------------------|-------------------------------------|
| Jumps to any page                  | Yes                        | No, only to the next one            |
| Has a total                        | Yes, except in a slice     | No                                  |
| Rows inserted while a client reads | Repeat or skip rows        | Do not shift the pages              |
| Deep pages                         | Slower the deeper they are | As fast as the first, with an index |

Use offset for numbered pages and cursor for large or growing collections, infinite scroll, and exports. The endpoint
decides, not the client. Each `Criteria` refuses the `page` member of the other.

### 02. How do I answer an invalid request?

The code of a `HttpQueryFailure` is `400` when the request is at fault, and `0` when the code of the endpoint is, such
as a field without a column. A handler that uses the code of an exception as the response status already answers with
the right one. The message, such as `Sort field <name> is not allowed.`, tells the client what to fix. This rule of
[tiny-blocks/http-error-handler](https://github.com/tiny-blocks/http-error-handler) sends it in the response:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\ErrorHandler\ExceptionMappingTable;
use TinyBlocks\Http\ErrorHandler\MappedError;
use TinyBlocks\HttpQuery\Exceptions\HttpQueryFailure;

$rule = ExceptionMappingTable::create()->whenSubclassOf(baseException: HttpQueryFailure::class);
$table = $rule->resolvesWith(resolver: static fn(HttpQueryFailure $error): MappedError => $error->getCode() === 0
    ? throw $error : new MappedError(code: 'INVALID_QUERY', status: $error->getCode(), message: $error->getMessage()));
```

It declines the code `0`, so a mistake of the endpoint is still answered as a `500`. A message never has a filter value
or a cursor, since they may be personal data.

### 03. Is the result safe from SQL injection?

Yes, as long as you bind the parameters. Only declared fields are accepted, only your columns are written in the SQL,
and the values come apart in `parameters()`.

## License

**Http Query** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
