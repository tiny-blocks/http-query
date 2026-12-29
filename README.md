# Http Query

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-query/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Reading a request](#reading-a-request)
        - [fromQuery](#fromquery)
        - [fromQueryWithDefaultSchema](#fromquerywithdefaultschema)
        - [defaultPerPage and maxPerPage](#defaultperpage-and-maxperpage)
        - [Answering an invalid request](#answering-an-invalid-request)
    + [Filtering](#filtering)
        - [filterable](#filterable)
        - [Operators](#operators)
        - [Value kinds](#value-kinds)
        - [comparisons](#comparisons)
        - [allowDisjunction](#allowdisjunction)
        - [toExpression](#toexpression)
    + [Sorting](#sorting)
        - [sortable](#sortable)
        - [defaultSort](#defaultsort)
        - [tieBreaker](#tiebreaker)
        - [echoTieBreaker](#echotiebreaker)
        - [maxSortFields](#maxsortfields)
        - [sort](#sort)
    + [Offset pagination](#offset-pagination)
        - [page](#page)
        - [slice](#slice)
        - [Contents of a page](#contents-of-a-page)
    + [Cursor pagination](#cursor-pagination)
        - [keyset](#keyset)
        - [Keyset::page](#keysetpage)
        - [map](#map)
        - [cursorKey](#cursorkey)
        - [Token](#token)
    + [Building the SQL](#building-the-sql)
        - [FilterColumns](#filtercolumns)
        - [Filters](#filters)
        - [SeekClause](#seekclause)
        - [SortClause](#sortclause)
        - [Every](#every)
        - [Custom operators](#custom-operators)
    + [Responding](#responding)
        - [toResponse](#toresponse)
        - [withMetadata](#withmetadata)
        - [preserving](#preserving)
        - [Links](#links)
    + [Polling a change feed](#polling-a-change-feed)
        - [pageAfter](#pageafter)
        - [cursorFor](#cursorfor)
        - [Rules for the consumers](#rules-for-the-consumers)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

Filtering, sorting, and pagination for HTTP endpoints that list a collection. You declare what a request may ask, and
the library validates the query string, gives you typed values and SQL fragments with bound parameters, and renders a
response with the `data`, `meta`, and `links` members of JSON:API and an RFC 8288 `Link` header.

It works with any PSR-7 request and never connects to a database. You run the query and hand over the rows.

Documentation: [tiny-blocks.github.io/http-query](https://tiny-blocks.github.io/http-query/)

## Installation

```bash
composer require tiny-blocks/http-query
```

## How to use

A `Schema` declares what a client may ask, a `Criteria` is a request validated against it, and a page renders the
response. The request here is the one of `nyholm/psr7`. Any PSR-7 request works as long as its `getQueryParams()` holds
the query, and one built by hand may need `withQueryParams()`.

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
$rows = [['id' => 4821, 'status' => 'paid']];

echo $criteria->page(items: $rows, total: 3)->toResponse(baseUri: '/v1/orders')->getBody();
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

Each short example below continues the last complete one above it.

### Reading a request

`Schema` is immutable, so keep the instance that each of its methods returns.

#### fromQuery

Validates the request against the schema. There is one `Criteria` per kind of pagination, `Offset\Criteria` and
`Cursor\Criteria`, and [the endpoint chooses one](#01-offset-or-cursor).

| Query parameter                 | Holds                                 | Without it        |
|---------------------------------|---------------------------------------|-------------------|
| `filter`                        | One [filter](#filtering) expression.  | No filter.        |
| `sort`                          | One [sort](#sorting) expression.      | The default sort. |
| `page[size]`                    | The number of rows.                   | `20`.             |
| `page[number]`, in offset pages | The page, from `1` on.                | `1`.              |
| `page[cursor]`, in cursor pages | The `next` cursor of the page before. | The first page.   |

The names are fixed. A parameter of the table with a wrong value is refused, and one with any other name is ignored,
except a member of `page`. The exceptions are in `TinyBlocks\HttpQuery\Exceptions`:

* Raises `PageParameterIsInvalid` when `page` is a plain value or a list, such as `page=3`.
* Raises `PageMemberNotAllowed` when `page` has a member that the endpoint does not read, such as `page[limit]`,
  `page[cursor]` in offset pages, or `page[number]` in cursor pages.
* Raises `PageSizeOutOfRange` when the size is not an integer, is below 1, or is above the maximum.
* Raises `PageNumberOutOfRange` when the number is not an integer, is below 1, or is so large that its offset
  does not fit in a PHP `int`.

The exceptions of the filter, the sort, and the cursor are explained in their topics.

#### fromQueryWithDefaultSchema

Validates the request of an endpoint without filters and sorts. It has the default page sizes and refuses any `filter`
or `sort`.

```php
Criteria::fromQueryWithDefaultSchema(request: new ServerRequest('GET', '/v1/orders'))->limit()->toInteger(); # 20
```

#### defaultPerPage and maxPerPage

Set the page size of a request without one, `20` by default or the maximum when it is smaller, and the largest one a
client may ask, `100` by default.

```php
$schema = Schema::create()->maxPerPage(maxPerPage: 500)->defaultPerPage(defaultPerPage: 200);
Criteria::fromQuery(schema: $schema, request: new ServerRequest('GET', '/v1/orders'))->limit()->toInteger(); # 200
```

Each call raises `PageSizeOutOfRange` when the default is above the maximum, so declare the maximum first.

#### Answering an invalid request

Every exception of the library implements `HttpQueryException`. Its code is `400` when the request is at fault, and
`0` when the code of the endpoint is, such as a field without a column. A handler that uses the code of an exception as
the response status already answers with the right one. The message, such as `Sort field <name> is not allowed.`, tells
the client what to fix. This rule of
[tiny-blocks/http-error-handler](https://github.com/tiny-blocks/http-error-handler) sends it in the response:

```php
$rule = ExceptionMappingTable::create()->whenSubclassOf(baseException: HttpQueryException::class);
$table = $rule->resolvesWith(resolver: static fn(HttpQueryException $error): MappedError => $error->getCode() === 0
    ? throw $error : new MappedError(code: 'INVALID_QUERY', status: $error->getCode(), message: $error->getMessage()));
```

It declines the code `0`, so a mistake of the endpoint is still answered as a `500`. A message never has a filter value
or a cursor, since they may be personal data.

### Filtering

`filter` is an [RSQL](https://github.com/jirutka/rsql-parser) expression, such as `status==paid;total=ge=100`. A client
puts between quotes a value that has a space or any of the characters `"'();,=!~<>`, as in `name=="John Smith"`.

Raises `FilterExpressionIsInvalid` when the expression cannot be read.

#### filterable

Allows a field and its operators. `allowedValues` lists the accepted values, and `valueKind` tells their
[kind](#value-kinds). Declare one of them for every field that is not free text, so a wrong value is refused before it
reaches the database. Declare each field once, because another call for the same field is ignored.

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

`fromQuery` then raises:

* `FilterFieldNotAllowed` when the field is not `filterable`.
* `FilterOperatorNotAllowed` when the operator is not declared for the field.
* `FilterValueNotAllowed` when a value is not in the list or not of the kind.

#### Operators

| Operator                          | Token   | Example                     | Matches                     |
|-----------------------------------|---------|-----------------------------|-----------------------------|
| `Operator::EQUAL`                 | `==`    | `status==paid`              | The value.                  |
| `Operator::NOT_EQUAL`             | `!=`    | `status!=paid`              | Any other value.            |
| `Operator::LESS_THAN`             | `=lt=`  | `total=lt=100`              | Values below.               |
| `Operator::LESS_THAN_OR_EQUAL`    | `=le=`  | `total=le=100`              | Values below, or equal.     |
| `Operator::GREATER_THAN`          | `=gt=`  | `total=gt=100`              | Values above.               |
| `Operator::GREATER_THAN_OR_EQUAL` | `=ge=`  | `total=ge=100`              | Values above, or equal.     |
| `Operator::IN`                    | `=in=`  | `status=in=(paid,pending)`  | Any value of the list.      |
| `Operator::NOT_IN`                | `=out=` | `status=out=(paid,pending)` | No value of the list.       |
| `Operator::STARTS_WITH`           | `=sw=`  | `name=sw=jo`                | Texts that start like this. |

Only `=in=` and `=out=` take a list. `=sw=` takes the value literally, so `%` and `_` are not wildcards. Whether a
comparison ignores case and accents depends on the collation of your column.

A client may also write `<`, `<=`, `>`, and `>=`, and the words ` and ` and ` or ` in place of `;` and `,`. The links
always carry the tokens of the table.

There is no operator for a text in the middle of the column, because the database cannot use an index for it. Write a
[custom operator](#custom-operators) when you accept that cost.

#### Value kinds

`ValueKind` tells what the values of a field, or of a [cursor](#cursorkey), look like.

| Kind       | Accepts                                                                        |
|------------|--------------------------------------------------------------------------------|
| `STRING`   | A non-empty string.                                                            |
| `BOOLEAN`  | `true` or `false`. In a cursor, a boolean, `0`, or `1`.                        |
| `DECIMAL`  | Digits with an optional minus and decimal part, such as `-9.99`.               |
| `INTEGER`  | Digits that fit in a PHP `int`, with an optional minus, such as `-7`.          |
| `UUID`     | A UUID with hyphens, in either letter case.                                    |
| `DATETIME` | An ISO 8601 date or date-time, such as `2026-01-15` or `2026-01-15T10:30:00Z`. |

A `DATETIME` must exist in the calendar, so `2026-02-30` is refused. In UTC, its year goes from 0001 to 9999. The time
may have up to nine decimal places and an offset such as `-03:00`. The value goes to the database as it came, and
[not every column reads the offset](#filtercolumns). A space in place of the `T` is accepted, and a client then needs
quotes: `created_at=ge="2026-01-15 10:30:00"`.

`matches` checks a value that does not come from a request:

```php
ValueKind::DATETIME->matches(value: '2026-02-30'); # false
```

#### comparisons

Returns the validated filter as a list of `Comparison`, all of them joined with AND. It is empty without a filter.
[Filters](#filters) renders the list as SQL. Read it yourself for any other kind of store.

| Method of `Comparison`   | Returns                                            | In `status==paid`   |
|--------------------------|----------------------------------------------------|---------------------|
| `field()`                | The field.                                         | `status`            |
| `operator()`             | The operator.                                      | `Operator::EQUAL`   |
| `values()`               | The values, always as strings. `=in=` has several. | `['paid']`          |
| `firstValue()`           | The first of them.                                 | `paid`              |
| `hasField(field:)`       | Whether it is about that field.                    | `true` for `status` |
| `hasOperator(operator:)` | Whether it uses that operator.                     | `true` for `EQUAL`  |

```php
$criteria->comparisons()[1]->field();      # name
$criteria->comparisons()[1]->firstValue(); # jo
```

#### allowDisjunction

Accepts OR and groups inside groups. `,` means OR, `;` means AND and binds first, and parentheses group, up to 32
levels. Without this option, only one comparison or several joined with `;` are accepted, and `fromQuery` raises
`FilterShapeNotSupported` for the rest.

**Read this filter with `Criteria::filter()`.** The list of `comparisons()` loses the groups, so a query built from it
returns the wrong rows.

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

Filters::fromTree(filter: $filter, columns: $columns)->sql();
# (ord.status = :filter_0 OR (ord.status = :filter_1 AND ord.total > :filter_2))
```

To walk the tree yourself, a `Filter` is a `Comparison` or a `Group`. A group has its children in `filters()` and its
connective in `operator()`, a `LogicalOperator` whose `sqlKeyword()` is `AND` or `OR`. `isEmpty()` tells that there is
no filter.

#### toExpression

Returns a `Comparison` or a `Group` as the text of a filter, for the code that calls an endpoint. A value with the
syntax of a filter goes between quotes, so it is always one value.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

$names = Comparison::of(field: 'name', values: ['Silva', 'John Smith', "O'Brien"], operator: Operator::IN);

$names->toExpression(); # name=in=(Silva,"John Smith","O'Brien")
```

`Group::of(filters:, operator:)` joins several, and one without comparisons gives an empty text. **The field is written
as given, so never take it from outside.** Encode the text as any other value of a query string.

### Sorting

`sort` is a list of fields separated by commas. A leading minus means descending, as in `-created_at,id`.

#### sortable

Lists the fields a client may sort by. The sort of the request replaces the [default one](#defaultsort).

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

$schema = Schema::create()->sortable(fields: ['name', 'created_at']);
$request = new ServerRequest('GET', '/v1/orders?sort=-created_at');

Criteria::fromQuery(schema: $schema, request: $request)->sort()->toExpression(); # -created_at
```

`fromQuery` raises `SortFieldNotAllowed` for any other field, and `SortExpressionIsInvalid` when the expression cannot
be read or repeats a field.

#### defaultSort

Sets the sort for a request without one. Its fields do not have to be `sortable`.

```php
$newestFirst = Schema::create()->defaultSort(sort: Sort::fromExpression(expression: '-created_at,id'));
```

`Sort::fromExpression` raises `SortExpressionIsInvalid` when the expression cannot be read.

#### tieBreaker

Completes every sort with a unique field. A sort by a field that repeats, such as a date, has no stable order, so a row
can appear on two pages or on none. A client may also sort by this field without `sortable`.

| Sort               | With `tieBreaker(field: 'id')`                               |
|--------------------|--------------------------------------------------------------|
| `-created_at`      | `-created_at,-id`. It takes the direction of the last field. |
| `-created_at,name` | `-created_at,name,id`                                        |
| `id,-name`         | `id,-name`. It is already there.                             |
| None               | `id`                                                         |

```php
$criteria = Criteria::fromQuery(schema: $schema->tieBreaker(field: 'id'), request: $request);
$criteria->sort()->toExpression(); # -created_at,-id
```

Raises `SortExpressionIsInvalid` when the field is empty, starts with a minus, or has a character that is not a letter,
a digit, `_`, `.`, or `-`.

#### echoTieBreaker

Makes the [links](#toresponse) show the completed sort. Without it, they repeat the sort as the client sent it. A
request without a sort has none in its links either way.

```php
$schema = $schema->tieBreaker(field: 'id')->echoTieBreaker();
$page = Criteria::fromQuery(schema: $schema, request: $request)->page(items: [], total: 0);
$page->toResponse(baseUri: '/v1/orders')->getHeaderLine('Link');
# </v1/orders?sort=-created_at%2C-id&page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="self"
```

#### maxSortFields

Limits how many fields a client may sort by, `10` by default. `0` refuses any sort of the client. The default sort and
the tie-breaker do not count. `fromQuery` raises `SortExpressionIsInvalid` above the limit.

```php
$schema = Schema::create()->sortable(fields: ['name', 'created_at'])->maxSortFields(maxSortFields: 1);
```

Raises `SortFieldLimitIsNegative` when the limit is below zero.

#### sort

`Criteria::sort()` returns the sort to apply, already completed. [SortClause](#sortclause) renders it as SQL.

| Method                               | Returns                                                                |
|--------------------------------------|------------------------------------------------------------------------|
| `orders()`                           | The list of `Order`, each with its `field()` and its `direction()`.    |
| `fields()`                           | The names of the fields.                                               |
| `isEmpty()`                          | Whether there is no sort.                                              |
| `toExpression()`                     | The sort as text.                                                      |
| `Order::direction()->sqlKeyword()`   | `ASC` or `DESC`.                                                       |
| `Order::direction()->seekOperator()` | `>` or `<`, the comparison that continues after a value in that order. |

```php
$order = Criteria::fromQuery(schema: $schema, request: $request)->sort()->orders()[0];
$order->field();                   # created_at
$order->direction()->sqlKeyword(); # DESC
```

### Offset pagination

Numbered pages, read with `Offset\Criteria`. `limit()` and `offset()` give the values of the query.

#### page

Builds the page from its rows and from the total of all pages.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;

$request = new ServerRequest('GET', '/v1/orders?page[number]=3&page[size]=20');
$criteria = Criteria::fromQueryWithDefaultSchema(request: $request);

$criteria->offset(); # 40

$rows = [['id' => 4821], ['id' => 4820]];
$page = $criteria->page(items: $rows, total: 480);

$page->totalPages(); # 24
$page->hasNext();    # true
```

Raises `TotalIsNegative` when the total is below zero.

#### slice

Builds the page without a total, for when counting is too expensive. Fetch one row more than the page size. The extra
row tells that there is a next page and is dropped.

```php
$criteria->limit()->plusOne()->toInteger();  # 21
$criteria->slice(items: $rows)->hasNext();   # false
$criteria->slice(items: $rows)->metadata();
# ['per_page' => 20, 'current_page' => 3, 'has_next' => false, 'has_previous' => true]
```

#### Contents of a page

`page` returns an `Offset\Page`, and `slice` an `Offset\Slice`. Both have [toResponse](#toresponse). The `Collection` of
the rows is the one of [tiny-blocks/collection](https://github.com/tiny-blocks/collection).

| Method                              | Returns                                          | In a slice |
|-------------------------------------|--------------------------------------------------|------------|
| `items()`                           | The rows, as a `Collection`.                     | Yes        |
| `offset()`, `currentPage()`         | The position of the page.                        | Yes        |
| `hasNext()`, `hasPrevious()`        | Whether there are neighbor pages.                | Yes        |
| `first()`, `previous()`, `next()`   | The `Offset\Pagination` of a page, or `null`.    | Yes        |
| `last()`, `total()`, `totalPages()` | The last page, the number of rows, and of pages. | No         |
| `metadata()`                        | The contents of `meta`.                          | Yes        |
| `navigation()`                      | The targets of the [links](#links).              | Yes        |
| [`withMetadata()`](#withmetadata)   | A copy with more entries in `meta`.              | No         |

An `Offset\Pagination` has `page()`, `limit()`, and `offset()`.

### Cursor pagination

A cursor continues after the last row read, so rows inserted meanwhile do not shift the pages. It only moves forward
and has no total. `Cursor\Criteria` reads the request, and [SeekClause](#seekclause) renders the condition of the query.

#### keyset

Returns what the query needs: the page size, the sort, and the values of the cursor.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['created_at'])->tieBreaker(field: 'id');
$request = new ServerRequest('GET', '/v1/orders?sort=-created_at&page[size]=1');
$keyset = Criteria::fromQuery(schema: $schema, request: $request)->keyset();

$keyset->limit()->plusOne()->toInteger(); # 2
$keyset->hasCursor();                     # false, this is the first page.
$keyset->cursor();                        # ['created_at' => null, 'id' => null]

# The rows of the query, with every field of the sort.
$rows = [
    ['id' => 4822, 'created_at' => '2026-01-29T14:10:00Z'],
    ['id' => 4821, 'created_at' => '2026-01-29T14:05:00Z']
];

$page = $keyset->page(items: $rows);

$page->hasNext();          # true
$page->items()->toArray(); # [['id' => 4822, 'created_at' => '2026-01-29T14:10:00Z']]
```

`orders()` returns the list of `Order`. A value of `cursor()` can also be null because the row had a null there, so ask
`hasCursor()` whether this is the first page.

**The last field of the sort must be unique,** or rows with equal values are skipped between two pages. A
[tie-breaker](#tiebreaker) guarantees it.

Raises `SortIsRequired` when there is no sort, no default sort, and no tie-breaker.

#### Keyset::page

Builds the `Cursor\Page`. As in [slice](#slice), it needs one row more than the page size.

The next cursor is read from the last row of the page, an array keyed by field. Raises `CursorKeyIsMissing` when there
is a next page and that row has no field of the sort, so select every one of them. For rows of any other shape, pass
`keysOf`, a closure that returns the values of a row in the order of the sort. **A null counts as a value, so `keysOf`
must not hide a missing field,** or the next pages repeat or lose rows.

```php
$orders = [(object)['id' => 4822, 'createdAt' => '2026-01-29'], (object)['id' => 4821, 'createdAt' => '2026-01-28']];
$other = $keyset->page(items: $orders, keysOf: static fn(object $order): array => [$order->createdAt, $order->id]);
$other->next()?->cursor()->toArray(); # ['2026-01-29', 4822]
```

An `Instant` goes into the cursor as ISO 8601 in UTC. **When a text column holds the date-time in another form, return
its text and not an `Instant`,** or rows are lost.

Rendering the page raises `CursorIsNotEncodable` when one of these values cannot be written as a single JSON value, such
as a binary identifier, a text with a null byte, a list, or a `DateTimeImmutable`.

A `Cursor\Page` has `items()`, `hasNext()`, `metadata()`, `navigation()`, and `next()`, the `Cursor\Pagination` of the
next page or `null`.

#### map

Changes the rows of the page for the response. The cursor still comes from the original rows, so select the fields of
the sort even when the response does not show them.

```php
$view = $page->map(transformation: static fn(array $row): array => ['id' => $row['id']]);
$view->items()->toArray(); # [['id' => 4822]]
```

#### cursorKey

Tells the [kind](#value-kinds) of the cursor values of a field. **A cursor is encoded, but not encrypted or signed, so
a client can read and forge its values.** Declare the kind of each field of the sort, so a value of another kind is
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
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()->tieBreaker(field: 'id')->cursorKey(field: 'id', valueKind: ValueKind::UUID);

$template = '/v1/orders?page[cursor]=%s';
$forged = Token::fromKeys(keys: ['not-a-uuid'])->toString();

try {
    Criteria::fromQuery(schema: $schema, request: new ServerRequest('GET', sprintf($template, $forged)));
} catch (CursorIsInvalid $exception) {
    $exception->field();     # id
    $exception->valueKind(); # ValueKind::UUID
}
```

`fromQuery` raises `CursorIsInvalid` when the cursor cannot be decoded, came from another sort, or has a value of the
wrong kind. In the last case, `field()` and `valueKind()` tell which. Otherwise they are `null`.

#### Token

A `Token` is the cursor itself, for when you build or read one by hand.

| Method                   | Does                                                                  |
|--------------------------|-----------------------------------------------------------------------|
| `Token::from(token:)`    | Reads the text of a client. An empty text is an absent cursor.        |
| `Token::fromKeys(keys:)` | Creates one from the values of a row, in the order of the sort.       |
| `Token::none()`          | Creates an absent cursor.                                             |
| `boundTo(sort:)`         | Ties it to a sort. Otherwise any sort with as many fields accepts it. |
| `toString()`             | Returns the text to send to the client.                               |
| `toArray()`              | Returns the values.                                                   |
| `keyedBy(fields:)`       | Returns the values keyed by field, all `null` when it is absent.      |
| `isAbsent()`             | Tells whether there is no cursor.                                     |

```php
$sort = Sort::fromExpression(expression: '-created_at,-id');
$token = Token::fromKeys(keys: ['2026-01-29', 4822])->boundTo(sort: $sort);
Token::from(token: $token->toString())->keyedBy(fields: ['created_at', 'id']);
# ['created_at' => '2026-01-29', 'id' => 4822]
```

The cursors of `Keyset::page` are already bound. `toArray`, `keyedBy`, and `boundTo` raise `CursorIsInvalid` when the
text cannot be decoded, `keyedBy` also when the number of fields differs, and `boundTo` also when it is bound to
another sort.

### Building the SQL

The classes of `TinyBlocks\HttpQuery\Clause` render the filter, the cursor, and the sort as fragments. You write the
rest of the statement.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Clause\SortClause;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()
    ->sortable(fields: ['paid_at'])
    ->tieBreaker(field: 'id')
    ->filterable(field: 'status', operators: [Operator::EQUAL]);

$template = '/v1/orders?filter=status==paid&sort=-paid_at,id&page[cursor]=%s';
$cursor = Token::fromKeys(keys: ['2026-01-29 14:10:00', 4822])->toString();
$criteria = Criteria::fromQuery(schema: $schema, request: new ServerRequest('GET', sprintf($template, $cursor)));
$keyset = $criteria->keyset();

$columns = FilterColumns::create()
    ->plain(field: 'id', column: 'ord.id')
    ->plain(field: 'status', column: 'ord.status')
    ->plain(field: 'paid_at', column: 'ord.paid_at');

$filters = Filters::from(columns: $columns, comparisons: $criteria->comparisons());
$where = Every::of($filters, SeekClause::from(keyset: $keyset, columns: $columns));
$order = SortClause::from(orders: $keyset->orders(), columns: $columns);

$sql = sprintf(
    'SELECT ord.id, ord.paid_at FROM orders AS ord %s ORDER BY %s LIMIT %d',
    $where->toWhere(),
    $order->sql(),
    $keyset->limit()->plusOne()->toInteger()
);

$where->parameters();
# ['filter_0' => 'paid', 'seek_0' => '2026-01-29 14:10:00', 'seek_1' => '2026-01-29 14:10:00', 'seek_2' => 4822]
```

Every fragment is a `SqlClause`, with `sql()`, `parameters()`, and `isEmpty()`. **Values are never written in the SQL.**
Bind `parameters()` as it is, and do not depend on the names in it. No name repeats in one fragment, so native prepared
statements work.

#### FilterColumns

Maps each field to its column, for the filter, the cursor, and the sort. Only these columns are written in the SQL.

| Method                               | Maps to                                                                   |
|--------------------------------------|---------------------------------------------------------------------------|
| `plain(field:, column:)`             | A column compared with the value as it came.                              |
| `boolean(field:, column:)`           | A column of flags. A filter binds `true` as `1` and anything else as `0`. |
| `wrapped(field:, column:, binding:)` | A column whose value goes through a function of the database.             |
| `dateTime(field:, column:)`          | A date-time column that does not read the offset of a value.              |
| `with(field:, column:)`              | A `FilterColumn`, created by its own method named like those above.       |
| `has(field:)`, `for(field:)`         | Whether the field is mapped, and its `FilterColumn`.                      |

```php
$binary = $columns->wrapped(field: 'id', column: 'ord.id', binding: 'UUID_TO_BIN(%s)');
Filters::from($binary, [Comparison::of(field: 'id', values: ['...'], operator: Operator::EQUAL)])->sql();
# ord.id = UUID_TO_BIN(:filter_0)
```

**A date-time stored as text and a `timestamp` of PostgreSQL ignore the offset of a value, so a filter returns the wrong
rows unless the field maps with `dateTime`.** It binds the value in UTC, as `2026-01-15 10:30:00`, so the column must be
in UTC too. Use `plain` for `timestamptz`, and for `DATETIME` and `TIMESTAMP` of MySQL.

**On SQLite, give an expression through `wrapped`, with a cast to its type,** or it is compared as text and returns the
wrong rows:

```php
$columns->wrapped(field: 'total', column: 'COALESCE(ord.total, 0)', binding: 'CAST(%s AS INTEGER)');
```

Every class that receives the columns raises `FilterColumnNotMapped` for a field without one.

#### Filters

Renders the filter. Use `Filters::from` with `comparisons()`, and `Filters::fromTree` with `filter()` when the schema
has [allowDisjunction](#allowdisjunction).

```php
$filters->sql();        # ord.status = :filter_0
$filters->parameters(); # ['filter_0' => 'paid']
```

Raises `FilterValueCountIsInvalid` when a `Comparison` that your code created does not have one value and its operator is
neither `IN` nor `NOT_IN`. A [custom operator](#custom-operators) receives any number of values.

#### SeekClause

Renders the condition that selects the rows after the cursor. It is empty on the first page.

```php
SeekClause::from(keyset: $keyset, columns: $columns)->sql();
# ((ord.paid_at < :seek_0 OR ord.paid_at IS NULL) OR (ord.paid_at = :seek_1 AND ord.id > :seek_2))
```

**When a column of the sort is nullable, use the method of your database, or rows are lost or repeated.**

| Method                         | Database                                                            |
|--------------------------------|---------------------------------------------------------------------|
| `SeekClause::from`             | MySQL, MariaDB, SQLite, and SQL Server. A null is the lowest value. |
| `SeekClause::withNullsHighest` | PostgreSQL and Oracle. A null is the highest value.                 |

When no column of the sort is nullable, both select the same rows, and on SQLite `withNullsHighest` makes better use of
the index in a descending sort.

**On MySQL, a sort by an `ENUM` or a `SET` column loses rows unless the field maps to its text,** as in
`plain(field: 'status', column: 'CAST(ord.status AS CHAR)')`.

#### SortClause

Renders the contents of `ORDER BY`. It has no parameters.

```php
$order->sql(); # ord.paid_at DESC, ord.id ASC
```

#### Every

Joins several fragments with AND and leaves out the empty ones. Use it to add conditions of your own, such as the tenant
of the user, each one a `Fragment`. A placeholder that repeats is renamed, so each condition keeps its value.

```php
$scope = Fragment::of(sql: 'ord.tenant = :tenant', parameters: ['tenant' => 'acme']);
Every::of($scope, $filters)->sql(); # ord.tenant = :tenant AND ord.status = :filter_0
```

`toWhere` returns the same SQL after `WHERE`, or an empty text when there is no condition:

```php
Every::of($scope)->toWhere(); # WHERE ord.tenant = :tenant
```

For a condition with behavior of its own, implement `SqlClause`. Put a top-level `OR` of yours in parentheses, and do
not write the name of a placeholder inside a text of the SQL, since it would be renamed too.

#### Custom operators

An `OperatorRenderer` replaces the SQL of an operator. Pass one or more after the other arguments of `Filters::from` or
`Filters::fromTree`. The first that `supports` the operator renders it. This one makes `==` search for a part of the
text.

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

`$offset` is the number of the first free placeholder. In this example, a `%` or a `_` sent by the client acts as a
wildcard. A renderer cannot add a new operator to the filter language.

### Responding

#### toResponse

Renders a page as a PSR-7 response: status 200, the rows in `data`, the pagination in `meta`, and the links both in the
body and in the `Link` header. Every link keeps the filter and the sort of the request.

**A row that is an object is written with every property, the private ones included, and its `jsonSerialize` is not
called.** Build the rows as arrays when an object holds a value that must not leave the server.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;

$request = new ServerRequest('GET', '/v1/orders?page[size]=1');
$criteria = Criteria::fromQueryWithDefaultSchema(request: $request);
$page = $criteria->slice(items: [['id' => 4821], ['id' => 4820]]);

$page->toResponse(baseUri: '/v1/orders')->getHeaderLine('Link');
# </v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=1>; rel="self",
# </v1/orders?page%5Bnumber%5D=1&page%5Bsize%5D=1>; rel="first",
# </v1/orders?page%5Bnumber%5D=2&page%5Bsize%5D=1>; rel="next"
```

A link to a page that does not exist is left out, such as `prev` on the first page.

| Page           | `meta`                                                     | Links                                  |
|----------------|------------------------------------------------------------|----------------------------------------|
| `Offset\Page`  | The same as `Offset\Slice`, with `total` and `total_pages` | The same as `Offset\Slice`, and `last` |
| `Offset\Slice` | `per_page`, `current_page`, `has_next`, `has_previous`     | `self`, `first`, `prev`, `next`        |
| `Cursor\Page`  | `per_page`, `has_next`                                     | `self`, `next`                         |

#### withMetadata

Adds entries to the `meta` of an `Offset\Page` or a `Cursor\Page`, such as a counter of your own. Several calls add up.
An entry with the name of one of the pagination is ignored.

```php
$page = $criteria->page(items: [], total: 0)->withMetadata(metadata: ['unread_count' => 7, 'per_page' => 99]);
$page->metadata()['unread_count']; # 7
$page->metadata()['per_page'];     # 1
```

#### preserving

Makes the links keep other query parameters of the endpoint, such as a period. **Without it, whoever follows a link
loses them.** Declaring `window` also keeps `window[from]` and `window[to]`. Another call replaces the list.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->preserving(parameters: ['from']);
$request = new ServerRequest('GET', '/v1/orders?from=2026-10-01T00:00:00Z');
$page = Criteria::fromQuery(schema: $schema, request: $request)->page(items: [], total: 0);

$page->toResponse(baseUri: '/v1/orders')->getHeaderLine('Link');
# </v1/orders?from=2026-10-01T00%3A00%3A00Z&page%5Bnumber%5D=1&page%5Bsize%5D=20>; rel="self"
```

Raises `PreservedParameterIsInvalid` when a name is empty, has brackets, or is `filter`, `sort`, or `page`.

#### Links

Renders the navigation when you do not use the response of `toResponse`, or when no request is involved.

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
$links->toHeader();        # The Link header, from tiny-blocks/http.
```

`preserved` is optional. The targets and `self` are one of these:

| Method                          | Creates                                             |
|---------------------------------|-----------------------------------------------------|
| `Offset\Pagination::fromPage`   | A page by its number.                               |
| `Offset\Pagination::fromOffset` | The page of a `limit` and an `offset`.              |
| `Cursor\Pagination::from`       | A page of `perPage` rows after a [`Token`](#token). |

`Offset\Page::from`, `Offset\Slice::from`, `Cursor\Page::from`, and `Cursor\Keyset::from` start from the same parts.

They raise `PageSizeOutOfRange` and `PageNumberOutOfRange` for a number below 1, and `OffsetOutOfRange` for an offset
that is negative or is `PHP_INT_MAX`. `PreservedParameters::from` raises `PreservedParameterIsInvalid` for a refused
[name](#preserving), and for a value that is not a string or a nested array of strings.

### Polling a change feed

A change feed lists rows by the moment they last changed, then by identifier, and a consumer polls it for news. Unlike a
list, it has no end, so every poll returns a cursor.

#### pageAfter

Returns the `Cursor\FeedPage` of a poll, with the rows, the cursor of the next poll, and whether to poll again at once.
The cursor goes back by an overlap, because a transaction that takes long can commit a row older than the last one read.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\ChangeFeed;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Instant;

$feed = ChangeFeed::from(overlap: Duration::fromMinutes(minutes: 2), lowestId: 0);

# Take the moment before the query runs. The rows are ordered by changed_at and id, both ascending.
$readAt = Instant::fromString(value: '2026-01-15T10:32:00+00:00');
$rows = [['id' => 42, 'changed_at' => '2026-01-15 10:31:30.000000']];

$page = $feed->pageAfter(
    items: $rows,
    limit: Limit::of(size: 100),
    keysOf: static fn(array $row): array => [$row['changed_at'], $row['id']],
    readAt: $readAt
);

$page->cursor()->toArray(); # ['2026-01-15 10:30:00.000000', 0]

echo $page->toResponse()->getBody();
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

The consumer sends the cursor back in the next poll. `has_next` is true when the page is full. `toResponse` writes the
rows as [the other pages do](#toresponse), and there are no links. A `FeedPage` also has `items()`, `hasNext()`,
`metadata()`, and [map](#map), and `FeedPage::from` creates one from a cursor you already have. `cursorAfter` takes the
same arguments as `pageAfter` and returns only the cursor.

| The query returned                                  | The next poll starts         |
|-----------------------------------------------------|------------------------------|
| A full page                                         | After its last row.          |
| Fewer rows, the last one changed before the overlap | After its last row.          |
| Fewer rows, the last one changed within the overlap | At the start of the overlap. |
| No rows                                             | At the start of the overlap. |

`lowestId` is a value ordered before every identifier, such as `00000000-0000-0000-0000-000000000000` for UUIDs.
**Store `changed_at` in UTC, and read the feed in a database session that is in UTC,** because PostgreSQL reads
`timestamptz`, and MySQL reads `TIMESTAMP`, in the timezone of the session. The start of the overlap is written in UTC,
as in the example, so with another timezone rows are missed or repeated.

**The overlap must be longer than your longest write transaction,** plus the time a consumer takes to read the full
pages and any difference between the clocks of the rows and of `readAt`. A row outside it is missed.

Raises `PageSizeOutOfRange` when the limit is below 1. Raises `InvalidInstant`, of
[tiny-blocks/time](https://github.com/tiny-blocks/time), when the last row has something else in place of the moment.

#### cursorFor

`Schema::cursorFor` validates a cursor that came in another parameter, such as `after`, against each
[cursorKey](#cursorkey). An endpoint that reads it from `page[cursor]` only needs a `defaultSort` of `changed_at,id`.

```php
$schema = Schema::create()->cursorKey(field: 'changed_at', valueKind: ValueKind::DATETIME);
$sort = Sort::fromExpression(expression: 'changed_at,id');
$schema->cursorFor(sort: $sort, cursor: $page->cursor())->keyedBy(fields: $sort->fields());
# ['changed_at' => '2026-01-15 10:30:00.000000', 'id' => 0]
```

Raises `CursorIsInvalid` as `fromQuery` does. The first poll has no cursor, and `Token::from` accepts its empty text.

#### Rules for the consumers

Write these two rules in the documentation of your feed:

* **Rows repeat.** The consumer discards a row whose identifier and moment of change it already has.
* **Poll again at once while `has_next` is true.** Only a page that is not full has the overlap, so a consumer that stops
  after a full one can miss rows.

## FAQ

### 01. Offset or cursor?

|                                    | Offset                     | Cursor                              |
|------------------------------------|----------------------------|-------------------------------------|
| Jumps to any page                  | Yes                        | No, only to the next one            |
| Has a total                        | Yes, except in a slice     | No                                  |
| Rows inserted while a client reads | Repeat or skip rows        | Do not shift the pages              |
| Deep pages                         | Slower the deeper they are | As fast as the first, with an index |

Use offset for numbered pages and cursor for large or growing collections, infinite scroll, and exports. The endpoint
decides, not the client. Each `Criteria` ignores the `page` parameter of the other.

### 02. Is the result safe from SQL injection?

Yes, as long as you bind the parameters. Only declared fields are accepted, only your columns are written in the SQL,
and the values come apart in `parameters()`.

## License

**Http Query** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
