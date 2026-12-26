# Http Query

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-query/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Declaring what a request may ask](#declaring-what-a-request-may-ask)
    + [Filtering](#filtering)
    + [Sorting](#sorting)
    + [Offset pagination](#offset-pagination)
    + [Cursor pagination](#cursor-pagination)
        - [Validating the cursor](#validating-the-cursor)
    + [Building the SQL](#building-the-sql)
        - [Custom operators](#custom-operators)
    + [Customizing the response](#customizing-the-response)
        - [Keeping other query parameters](#keeping-other-query-parameters)
        - [Adding meta entries](#adding-meta-entries)
        - [Building links by hand](#building-links-by-hand)
    + [Polling a change feed](#polling-a-change-feed)
    + [Handling failures](#handling-failures)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

Filtering, sorting, and pagination for HTTP endpoints that list a collection. You declare what a request may ask, and
the library validates the query string, gives you typed values and SQL fragments with bound parameters, and renders a
JSON:API response with an RFC 8288 `Link` header.

It works with any PSR-7 request and never connects to a database. You run the query and hand over the rows.

## Installation

```bash
composer require tiny-blocks/http-query
```

## How to use

The examples use the messages of `nyholm/psr7`. Any PSR-7 implementation works.

### Declaring what a request may ask

A `Schema` lists the fields a client may filter and sort by. Everything else is refused. `Criteria::fromQuery`
validates a request against it.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->sortable(fields: ['created_at', 'id'])
    ->filterable(field: 'total', operators: [Operator::GREATER_THAN_OR_EQUAL], valueKind: ValueKind::INTEGER)
    ->filterable(field: 'status', operators: [Operator::EQUAL, Operator::IN], allowedValues: ['paid', 'pending'])
    ->defaultSort(sort: Sort::fromExpression(expression: '-created_at'));

$request = new ServerRequest('GET', '/v1/orders?filter=status==paid;total=ge=100&page[number]=3');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

$criteria->comparisons()[0]->field();  # status
$criteria->comparisons()[0]->values(); # ['paid']
$criteria->sort()->toExpression();     # -created_at
$criteria->limit()->toInteger();       # 20
$criteria->offset();                   # 40
```

There is one `Criteria` per kind of pagination, `Offset\Criteria` and `Cursor\Criteria`. An endpoint without filters
and sorts can call `Criteria::fromQueryWithDefaultSchema(request: $request)`.

| `Schema` method    | Declares                                                                    | Default     |
|--------------------|-----------------------------------------------------------------------------|-------------|
| `filterable`       | A field, its operators, and optionally its `valueKind` and `allowedValues`. | None        |
| `sortable`         | The fields a client may sort by.                                            | None        |
| `defaultSort`      | The sort of a request without one.                                          | None        |
| `tieBreaker`       | The unique field that completes every [sort](#sorting).                     | None        |
| `echoTieBreaker`   | That the links also show the tie-breaker.                                   | Not shown   |
| `maxSortFields`    | How many fields a client may sort by.                                       | `10`        |
| `maxPerPage`       | The largest page size.                                                      | `100`       |
| `defaultPerPage`   | The page size of a request without one.                                     | `20`        |
| `allowDisjunction` | That filters may use OR and nested groups.                                  | AND only    |
| `cursorKey`        | The `ValueKind` of a [cursor value](#validating-the-cursor).                | Not checked |
| `preserving`       | [Other parameters](#keeping-other-query-parameters) that the links keep.    | None        |

The query parameters are `filter`, `sort`, `page[size]`, and `page[number]` or `page[cursor]`. Their names are fixed.
`Schema` is immutable, so keep the instance each method returns.

### Filtering

`filter` is an RSQL expression. `;` means AND, `,` means OR, and parentheses group. A client quotes a value that has a
space or one of these characters, as in `name=="John Smith"`.

| Operator                          | Token   | Example                     |
|-----------------------------------|---------|-----------------------------|
| `Operator::EQUAL`                 | `==`    | `status==paid`              |
| `Operator::NOT_EQUAL`             | `!=`    | `status!=paid`              |
| `Operator::LESS_THAN`             | `=lt=`  | `total=lt=100`              |
| `Operator::LESS_THAN_OR_EQUAL`    | `=le=`  | `total=le=100`              |
| `Operator::GREATER_THAN`          | `=gt=`  | `total=gt=100`              |
| `Operator::GREATER_THAN_OR_EQUAL` | `=ge=`  | `total=ge=100`              |
| `Operator::IN`                    | `=in=`  | `status=in=(paid,pending)`  |
| `Operator::NOT_IN`                | `=out=` | `status=out=(paid,pending)` |
| `Operator::STARTS_WITH`           | `=sw=`  | `name=sw=jo`                |

`=sw=` takes the value literally, so `%` and `_` are not wildcards. Whether it ignores case and accents depends on the
collation of your column. There is no "contains" operator, because it cannot use an index. Write a
[custom operator](#custom-operators) when you accept that cost.

Declare a `valueKind` for every field that is not free text, so a wrong value is refused before it reaches the
database.

| Kind                  | Accepts                                                                        |
|-----------------------|--------------------------------------------------------------------------------|
| `ValueKind::STRING`   | A non-empty string.                                                            |
| `ValueKind::INTEGER`  | An integer that fits in a PHP `int`, such as `-7`.                             |
| `ValueKind::UUID`     | A hyphenated UUID in either letter case.                                       |
| `ValueKind::DATETIME` | An existing date or date-time, such as `2026-01-15` or `2026-01-15T10:30:00Z`. |

`Criteria::comparisons()` returns a list of `Comparison`, with `field()`, `operator()`, `values()`, `firstValue()`,
`hasField()`, and `hasOperator()`. With `allowDisjunction` that list loses the groups, so read the tree instead, from
`Criteria::filter()`. It is a `Comparison` or a `Group`, whose `operator()->sqlKeyword()` is `AND` or `OR` and whose
`filters()` are its children.

### Sorting

`sort` is a list of fields separated by commas, where a leading minus means descending. The sort of the request
replaces the default one.

A sort by a field that repeats, such as a date, has no stable order between pages. Declare a unique `tieBreaker`, which
completes every sort in the direction of its last field. A client may sort by it without `sortable`.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['created_at'])->tieBreaker(field: 'id');
$request = new ServerRequest('GET', '/v1/orders?sort=-created_at');
$sort = Criteria::fromQuery(schema: $schema, request: $request)->sort();

$sort->toExpression();                         # -created_at,-id
$sort->orders()[0]->field();                   # created_at
$sort->orders()[0]->direction()->sqlKeyword(); # DESC
```

The links keep the sort as the client sent it, unless the schema declares `echoTieBreaker`.

### Offset pagination

`page` receives the total and the rows of the current page, and `toResponse` renders them.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['id']);
$request = new ServerRequest('GET', '/v1/orders?sort=-id&page[number]=2&page[size]=1');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

# Fetch them with $criteria->limit() and $criteria->offset().
$rows = [['id' => 4821, 'status' => 'paid']];

$page = $criteria->page(items: $rows, total: 3);
$response = $page->toResponse(baseUri: '/v1/orders');

$page->totalPages();              # 3
$response->getStatusCode();       # 200
$response->getHeaderLine('Link'); # The same links, as </v1/orders?...>; rel="self", and so on.
echo $response->getBody();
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
        "self": "/v1/orders?sort=-id&page[number]=2&page[size]=1",
        "first": "/v1/orders?sort=-id&page[number]=1&page[size]=1",
        "prev": "/v1/orders?sort=-id&page[number]=1&page[size]=1",
        "next": "/v1/orders?sort=-id&page[number]=3&page[size]=1",
        "last": "/v1/orders?sort=-id&page[number]=3&page[size]=1"
    }
}
```

A relation that does not exist is absent, such as `prev` on the first page.

When counting is too expensive, fetch `$criteria->limit()->plusOne()` rows and call `$criteria->slice(items: $rows)`.
The extra row tells that there is a next page and is not returned. An `Offset\Slice` has no total and no `last` link.

| Method of `Offset\Page`       | Returns                                                     | In `Offset\Slice` |
|-------------------------------|-------------------------------------------------------------|-------------------|
| `items`                       | The rows, as a `Collection`.                                | Yes               |
| `offset`, `currentPage`       | The position of the page.                                   | Yes               |
| `hasNext`, `hasPrevious`      | Whether there are neighbor pages.                           | Yes               |
| `first`, `previous`, `next`   | The `Offset\Pagination` of a page, or `null`.               | Yes               |
| `last`, `total`, `totalPages` | The last page, the number of rows, and the number of pages. | No                |
| `metadata`, `navigation`      | The contents of `meta`, and the link targets.               | Yes               |

### Cursor pagination

A cursor continues after the last row read, so deep pages stay fast and rows inserted meanwhile do not shift the
pages. It only moves forward and has no total.

`keyset()` returns what the query needs. Fetch one row more than the page size and pass the rows to `page`.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['created_at'])->tieBreaker(field: 'id');
$request = new ServerRequest('GET', '/v1/orders?sort=-created_at&page[size]=1');
$keyset = Criteria::fromQuery(schema: $schema, request: $request)->keyset();

$keyset->hasCursor();                     # false, this is the first page.
$keyset->cursor();                        # ['created_at' => null, 'id' => null]
$keyset->limit()->plusOne()->toInteger(); # 2

# The rows of the query, with every field of the sort.
$rows = [
    ['id' => 4822, 'created_at' => '2026-01-29T14:10:00Z'],
    ['id' => 4821, 'created_at' => '2026-01-29T14:05:00Z']
];

$page = $keyset->page(items: $rows)->map(transformation: static fn(array $row): array => ['id' => $row['id']]);

$page->hasNext();          # true
$page->items()->toArray(); # [['id' => 4822]]
echo $page->toResponse(baseUri: '/v1/orders')->getBody();
```

The `meta` has `per_page` and `has_next`, and the links are `self` and `next`. `next()` returns the
`Cursor\Pagination` of the next page, or `null`.

* **The last sort field must be unique.** Otherwise rows with equal values are skipped between two pages. A
  `tieBreaker` guarantees it.
* **The sort may not be empty.** Without a sort, a `defaultSort`, or a `tieBreaker`, `keyset()` raises `SortIsRequired`.
* **The rows are read as arrays keyed by field.** For any other shape pass `keysOf`, a closure that returns the values
  of a row in the order of the sort. Use `map` to change the rows after that.

#### Validating the cursor

The cursor is encoded, not encrypted, and it is not authenticated. A client can read and forge its values, so declare a
`cursorKey` for each sort field.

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
$request = new ServerRequest('GET', sprintf($template, $forged));

try {
    Criteria::fromQuery(schema: $schema, request: $request);
} catch (CursorIsInvalid $exception) {
    echo $exception->field(); # id
}
```

The kind describes the value as your rows hold it, so `ValueKind::DATETIME` also accepts `2026-01-15 10:30:00.000000`. A
field without a `cursorKey` is not checked.

A cursor sent with another sort than the one that produced it also raises `CursorIsInvalid`.

`Token::from` decodes a token, `toArray` returns its values, `keyedBy` keys them by field, `isAbsent` tells that there
is none, and `toString` encodes it. A token of `Token::fromKeys` is accepted with any sort of as many fields, unless you
bind it with `boundTo(sort: $sort)`.

### Building the SQL

The classes of `Clause` render the filter, the cursor, and the sort as SQL fragments. `FilterColumns` maps each field to
its column. You write the rest of the statement.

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
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()
    ->tieBreaker(field: 'id')
    ->filterable(field: 'status', operators: [Operator::EQUAL]);

$request = new ServerRequest('GET', '/v1/orders?filter=status==paid');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);
$keyset = $criteria->keyset();

$columns = FilterColumns::create()
    ->plain(field: 'status', column: 'ord.status')
    ->wrapped(field: 'id', column: 'ord.id', binding: 'UUID_TO_BIN(%s)');

$where = Every::of(
    Filters::from(columns: $columns, comparisons: $criteria->comparisons()),
    SeekClause::from(keyset: $keyset, columns: $columns)
);
$order = SortClause::from(orders: $keyset->orders(), columns: $columns);

$where->isEmpty();    # false. When it is true, leave the WHERE out.
$where->sql();        # ord.status = :filter_0
$where->parameters(); # ['filter_0' => 'paid']
$order->sql();        # ord.id ASC
```

| Class           | Renders                                                                                                 |
|-----------------|---------------------------------------------------------------------------------------------------------|
| `Filters`       | The filter. With `allowDisjunction`, use `Filters::fromTree(filter: ..., columns: ...)`.                |
| `SeekClause`    | The rows after the cursor, empty on the first page.                                                     |
| `SortClause`    | The contents of `ORDER BY`.                                                                             |
| `Every`         | Several clauses joined with `AND`, without the empty ones.                                              |
| `FilterColumns` | Nothing. Maps with `plain`, `boolean` (binds `true` as `1`), `wrapped`, or `with` for a `FilterColumn`. |

* **Security.** Values never enter the SQL. Bind `parameters()` as it is, and do not depend on the names in it.
* **Your own conditions.** Implement `SqlClause` and pass it to `Every`, for a tenant scope for example. Placeholders
  that repeat are renamed. Put a top-level `OR` of yours in parentheses.
* **Nullable sort columns.** `SeekClause::from` is for MySQL, MariaDB, SQLite, and SQL Server, which order nulls as the
  lowest value. Use `SeekClause::withNullsHighest` for PostgreSQL and Oracle. With the wrong one, rows are lost or
  repeated.

#### Custom operators

An `OperatorRenderer` replaces the SQL of an operator. This one makes `==` search for a part of the text.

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

        return Fragment::of(
            sql: sprintf('%s LIKE :%s', $column->column(), $name),
            parameters: [$name => sprintf('%%%s%%', $comparison->firstValue())]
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

$filters->sql();        # cli.name LIKE :filter_0
$filters->parameters(); # ['filter_0' => '%silva%']
```

In this example a `%` or a `_` sent by the client acts as a wildcard. A renderer cannot add a new operator to the filter
language.

### Customizing the response

#### Keeping other query parameters

The links keep `filter`, `sort`, and the page. Declare any other parameter of the endpoint with `preserving`, or
following a link loses it.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->preserving(parameters: ['from']);
$request = new ServerRequest('GET', '/v1/orders?from=2026-10-01');
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

echo $criteria->page(items: [], total: 0)->toResponse(baseUri: '/v1/orders')->getHeaderLine('Link');
# </v1/orders?from=2026-10-01&page[number]=1&page[size]=20>; rel="self"
```

Declaring `window` also keeps `window[from]` and `window[to]`.

#### Adding meta entries

`withMetadata` adds entries to the `meta` of an `Offset\Page` or a `Cursor\Page`. It cannot replace an entry of the
pagination.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Offset\Criteria;

$criteria = Criteria::fromQueryWithDefaultSchema(request: new ServerRequest('GET', '/v1/notifications'));
$page = $criteria->page(items: [], total: 0)->withMetadata(metadata: ['unread_count' => 7]);

$page->metadata()['unread_count']; # 7
```

#### Building links by hand

`Links` renders the navigation when the response is not the one of `toResponse`, or when no request is involved.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\Links;
use TinyBlocks\HttpQuery\Navigation;
use TinyBlocks\HttpQuery\Offset\Pagination;
use TinyBlocks\HttpQuery\Sort;

$links = Links::from(
    self: Pagination::fromPage(page: 1, perPage: 20),
    sort: Sort::fromExpression(expression: '-id'),
    filter: Group::none(),
    baseUri: '/v1/orders',
    navigation: Navigation::empty()->with(
        target: Pagination::fromPage(page: 2, perPage: 20),
        relation: LinkRelation::NEXT
    )
);

$links->toArray();  # ['self' => '/v1/orders?sort=-id&page[number]=1&page[size]=20', 'next' => ...]
$links->toHeader(); # The Link header, from tiny-blocks/http.
```

`Pagination::fromOffset` starts from an offset, and `Cursor\Pagination::from` from a `Token`. `Links::from` also takes
`preserved`, a `PreservedParameters`. `Offset\Page::from`, `Offset\Slice::from`, and `Cursor\Page::from` build a page the
same way.

### Polling a change feed

A change feed lists rows by the moment they last changed, and a consumer polls it for news. `ChangeFeed` returns the
cursor of the next poll, also when there are no rows. It goes back by an overlap, because a transaction that takes
long can commit a row older than the last one read.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\ChangeFeed;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Instant;

$feed = ChangeFeed::from(overlap: Duration::fromMinutes(minutes: 2), lowestId: 0);

# The rows are ordered by changed_at and id, both ascending.
$rows = [['id' => 42, 'changed_at' => '2026-01-15 10:31:30.000000']];

$cursor = $feed->cursorAfter(
    items: $rows,
    limit: Limit::of(size: 100),
    keysOf: static fn(array $row): array => [$row['changed_at'], $row['id']],
    readAt: Instant::fromString(value: '2026-01-15T10:32:00+00:00')
);

$cursor->toArray();  # ['2026-01-15 10:30:00.000000', 0]
$cursor->toString(); # Return it with the rows. The consumer sends it back as page[cursor].
```

Take `readAt` before the query runs. The cursor carries a moment in UTC, written as in the example, so store
`changed_at` in UTC. Otherwise rows are missed or repeated. `lowestId` is a value ordered before every identifier, such as
`00000000-0000-0000-0000-000000000000` for UUIDs. To receive the token in another parameter, validate it with
`Schema::cursorFor(sort: $sort, cursor: Token::from(token: $value))`.

Document this for the consumers of your feed:

* **Rows repeat.** The consumer must discard a row whose identifier and moment of change it already has.
* **A full page means poll again at once.** Only the page that is not full has the overlap.
* **The overlap must be longer than your longest write transaction,** plus the time to read the full pages and any
  difference between clocks. A row outside it is missed.

### Handling failures

Every exception implements `HttpQueryException`. The code is `400` when the request is at fault and `0` when your code
is, so it maps directly to the response status. No message has a filter value or a cursor, which may be personal data.

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use TinyBlocks\HttpQuery\Exceptions\HttpQueryException;
use TinyBlocks\HttpQuery\Offset\Criteria;

try {
    Criteria::fromQueryWithDefaultSchema(request: new ServerRequest('GET', '/v1/orders?sort=name'));
} catch (HttpQueryException $exception) {
    $exception->getCode();         # 400
    echo $exception->getMessage(); # Sort field <name> is not allowed.
}
```

| Exception                     | Raised when                                                     | Code         |
|-------------------------------|-----------------------------------------------------------------|--------------|
| `FilterExpressionIsInvalid`   | The filter is not valid RSQL.                                   | `400`        |
| `FilterShapeNotSupported`     | The filter has OR or a nested group without `allowDisjunction`. | `400`        |
| `FilterFieldNotAllowed`       | The field is not `filterable`.                                  | `400`        |
| `FilterOperatorNotAllowed`    | The operator is not declared for the field.                     | `400`        |
| `FilterValueNotAllowed`       | The value is not allowed or is not of the kind.                 | `400`        |
| `SortFieldNotAllowed`         | The field is not `sortable`.                                    | `400`        |
| `SortExpressionIsInvalid`     | The sort is malformed, repeats a field, or has too many.        | `400` or `0` |
| `CursorIsInvalid`             | The cursor is malformed, of another sort, or not of the kind.   | `400`        |
| `PageParameterIsInvalid`      | `page` does not have the expected form.                         | `400`        |
| `PageSizeOutOfRange`          | The size is below 1, above the maximum, or not an integer.      | `400` or `0` |
| `PageNumberOutOfRange`        | The number is below 1 or too large.                             | `400` or `0` |
| `PreservedParameterIsInvalid` | A preserved parameter has a refused name or value.              | `400` or `0` |
| `SortIsRequired`              | `keyset()` has no sort.                                         | `0`          |
| `FilterColumnNotMapped`       | A field has no column in `FilterColumns`.                       | `0`          |
| `OffsetOutOfRange`            | An offset is negative or too large.                             | `0`          |
| `TotalIsNegative`             | The total is negative.                                          | `0`          |
| `SortFieldLimitIsNegative`    | `maxSortFields` is negative.                                    | `0`          |

## FAQ

### 01. Offset or cursor?

Use offset when people jump between numbered pages or need the total. Use cursor for large or growing collections,
infinite scroll, and exports. The endpoint decides, and each `Criteria` reads only its own `page` parameters.

### 02. Is the result safe from SQL injection?

Yes, as long as you bind the parameters. Only declared fields are accepted, only your columns are written in the SQL,
and the values come apart in `parameters()`.

## License

**Http Query** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
