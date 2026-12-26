# Http Query

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http-query/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Declaring the query contract](#declaring-the-query-contract)
    + [Filtering with RSQL](#filtering-with-rsql)
    + [Sorting](#sorting)
    + [Offset pagination](#offset-pagination)
    + [Cursor pagination](#cursor-pagination)
    + [Polling a change feed](#polling-a-change-feed)
    + [Building the store query](#building-the-store-query)
    + [Rendering navigation links](#rendering-navigation-links)
    + [Preserving other query parameters](#preserving-other-query-parameters)
    + [Handling failures](#handling-failures)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

A typed, framework-independent toolkit for querying an HTTP collection endpoint. The endpoint declares the query
contract once on a `Schema`, the library parses an incoming request query string against it, and the consumer reads an
already-validated result: a conjunction of comparisons for filtering, an effective sort, and a pagination view. The
result renders as a JSON:API response carrying an RFC 8288 `Link` header and a body `links` object.

The library never touches a data store. It turns the query string into value objects the consumer applies to its own
store, and it renders the response the consumer returns. Every computation is O (1) value-object math over the inputs
the consumer supplies.

The pagination approach is a fixed decision of the endpoint, not a runtime property of a request. The public API splits
into two contexts, `Cursor` and `Offset`, each complete and approach-only, with the building blocks common to both at
the root. Each page renders a `self` link consistent with its own approach, so a cursor page renders a cursor `self`
and an offset page renders an offset `self`.

## Installation

```bash
composer require tiny-blocks/http-query
```

## How to use

There are two entry points, one per pagination approach. `TinyBlocks\HttpQuery\Offset\Criteria` reads an offset request
(`page[number]`, `page[size]`) and builds offset pages, while `TinyBlocks\HttpQuery\Cursor\Criteria` reads a keyset
request (`page[cursor]`, `page[size]`) and builds forward-only cursor pages. Both read the same `filter` and `sort`
parameters, validate them against the schema, and expose the same `comparisons()` and `sort()` building blocks.

### Declaring the query contract

`Schema` is the contract of the query an endpoint accepts. `filterable` declares a field with its permitted operators
and, optionally, the permitted values and the `ValueKind` every value must match. `sortable` declares the fields the
client may sort by. `cursorKey` declares the `ValueKind` every cursor value of a field must match (see
[Cursor pagination](#cursor-pagination)). `defaultSort` declares the sort applied when the client sends none.
`tieBreaker` declares the unique field that completes every effective sort, and `echoTieBreaker` makes the navigation
links carry it too (see [Sorting](#sorting)). `maxSortFields` bounds how many fields the client may sort by, and
`maxPerPage` and `defaultPerPage` bound the page size. The query parameter names follow JSON:API and are fixed:
`filter`, `sort`, and the `page` family.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->maxPerPage(maxPerPage: 100)
    ->sortable(fields: ['created_at', 'id'])
    ->defaultSort(sort: Sort::fromExpression(expression: '-created_at'))
    ->filterable(field: 'total', operators: [Operator::GREATER_THAN_OR_EQUAL], valueKind: ValueKind::INTEGER)
    ->filterable(field: 'status', operators: [Operator::EQUAL, Operator::IN], allowedValues: ['paid', 'pending']);

# GET /v1/orders?filter=status==paid;total=ge=100&sort=-created_at,id&page[number]=3&page[size]=20
/** @var ServerRequestInterface $request */
$criteria = Criteria::fromQuery(schema: $schema, request: $request);
```

For an endpoint that declares no contract, `Criteria::fromQueryWithDefaultSchema` is the request-only entry point. It
applies the default schema, an empty contract: the default page-size bounds, no filterable or sortable field, and no
default sort. Any incoming filter or sort is then rejected. Both `Offset\Criteria` and `Cursor\Criteria` expose it, so
either pagination parses a request without building a schema.

| Setting          | Default | Meaning                                                                    |
|------------------|---------|----------------------------------------------------------------------------|
| `defaultPerPage` | `20`    | The page size applied when the query omits one.                            |
| `maxPerPage`     | `100`   | The maximum allowed page size.                                             |
| `maxSortFields`  | `10`    | The maximum number of client sort fields, where `0` refuses any of them.   |

A page size above `maxPerPage`, below 1, or that is not an integer (`page[size]=10abc`) raises `PageSizeOutOfRange`.

Every parameter has one form, and any other form is refused instead of ignored: `filter` and `sort` are single
expressions, so `filter[status]=paid` raises `FilterExpressionIsInvalid` and `sort[]=id` raises
`SortExpressionIsInvalid`. The page is given as `page[size]`, `page[number]`, or `page[cursor]`, each with a single
value, so a plain `page=3` or a list `page[]=3` raises `PageParameterIsInvalid`.

### Filtering with RSQL

The `filter` parameter is an RSQL expression. It is validated against the schema at parse and flattened into the
conjunction of comparisons the consumer applies to its store. `Criteria::comparisons()` returns that validated
`list<Comparison>`, empty when there is no filter.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;

# filter=status==paid;total=ge=100  ->  a validated list<Comparison>.
/** @var Criteria $criteria */
foreach ($criteria->comparisons() as $comparison) {
    $comparison->field();                                 # 'status', then 'total'.
    $comparison->values();                                # ['paid'], then ['100'].
    $comparison->firstValue();                            # The first compared value, 'paid'.
    $comparison->hasField(field: 'status');               # True for the status leaf.
    $comparison->hasOperator(operator: Operator::EQUAL);  # True for an equality leaf.
}
```

The supported operators map to their RSQL tokens through the `Operator` enum (`==`, `!=`, `=lt=`, `=gt=`, `=le=`,
`=ge=`, `=in=`, `=out=`, `=sw=`). The logical connectives map through the `LogicalOperator` enum, where `;` (AND) binds
tighter than `,` (OR), and parentheses group. `LogicalOperator::sqlKeyword` returns the SQL keyword joining a group's
children (`AND` or `OR`). By default, the filter must be a single comparison or an AND group of comparisons, and any
other shape raises `FilterShapeNotSupported`. A schema that calls `allowDisjunction` accepts OR groups and nested
groups, validates every leaf the same way, and the consumer then reads the full tree from `Criteria::filter()` to
render it. A list belongs to `=in=` and `=out=`, so a list of several values under any other operator, as in
`status==(paid,pending)`, is a malformed expression. A malformed expression raises `FilterExpressionIsInvalid`, and
anything outside the contract raises a dedicated exception, each implementing `HttpQueryException`.

| Exception                   | Raised when                                                                       |
|-----------------------------|-----------------------------------------------------------------------------------|
| `FilterExpressionIsInvalid` | The filter expression cannot be parsed as RSQL.                                   |
| `FilterShapeNotSupported`   | The filter is an OR group or a nested group and the schema disallows disjunction. |
| `FilterFieldNotAllowed`     | A comparison targets a field that was never declared filterable.                  |
| `FilterOperatorNotAllowed`  | A comparison uses an operator not allowed for its field.                          |
| `FilterValueNotAllowed`     | A compared value falls outside the permitted set or the expected kind.            |

A filter exception message names the field, the operator, or the value kind, never a compared value or the raw filter
expression, since a value such as a name or an email may be personal data.

### Prefix matching with `=sw=`

`=sw=` compares the value as a **literal prefix** of the column. It renders as an anchored `LIKE` so a B-tree index on
the column is still usable:

```sql
cli.name LIKE :filter_0 ESCAPE '!'
```

Only the trailing `%` is added by the library. Every `%`, `_`, and `!` inside the value is escaped before binding, so a
search for `100%` matches a name starting with the literal `100%` instead of expanding into a wildcard. There is no
unanchored counterpart (contains, ends with) by design: an unanchored comparison cannot use the index and degrades the
listing into a table scan as the data grows.

The escape character is `!` rather than the customary backslash on purpose. A backslash has to be written `'\\'` in a
SQL literal under the default MySQL mode and `'\'` under `NO_BACKSLASH_ESCAPES`, so no single spelling is valid in both.
Under `NO_BACKSLASH_ESCAPES` the backslash form fails with `Incorrect arguments to ESCAPE`. A `!` needs no quoting in
either mode, so the rendered predicate is independent of the server configuration.

**Case and accent sensitivity come from the column collation, not from this library.** The rendered SQL carries no
`COLLATE`, so a column declared `utf8mb4_0900_ai_ci` (accent-insensitive, case-insensitive) makes `jose` match `José`,
while a binary collation matches exactly. Declare the collation the endpoint promises.

`ValueKind` is the kind a value is validated against. For the multivalued operators (`=in=`, `=out=`) every value is
checked.

| Kind                  | Matches                                                                           |
|-----------------------|-----------------------------------------------------------------------------------|
| `ValueKind::UUID`     | A hyphenated UUID in either letter case, `01900000-0000-7099-8000-000000000001`.  |
| `ValueKind::STRING`   | A non-empty string.                                                               |
| `ValueKind::INTEGER`  | An optionally signed sequence of digits that fits in a PHP `int`, `-7` or `42`.   |
| `ValueKind::DATETIME` | A calendar date or date-time in ISO-8601, `2023-01-15` or `2023-01-15T10:30:00Z`. |

No kind accepts a trailing line break, so `42\n` or a UUID followed by `\n` is refused, and a UUID in URN form
(`urn:uuid:...`) is refused as well. An `INTEGER` is compared as text against `PHP_INT_MIN` and `PHP_INT_MAX`, so
`9223372036854775807` and `-9223372036854775808` match while `9223372036854775808` does not, and the consumer can cast
every accepted value to `int` without overflow. Leading zeros remain accepted.

A `DATETIME` is checked against the calendar and the clock, not only its shape:

| Part      | Accepted                                                                                        |
|-----------|-------------------------------------------------------------------------------------------------|
| Date      | A day that exists in the calendar, from `0001-01-01` to `9999-12-31` (`2026-02-30` is refused). |
| Separator | `T` or a single space (RFC 3339), so the stored SQL form `2026-09-14 09:00:00.000000` matches.  |
| Time      | An hour from `00` to `23`, a minute and a second from `00` to `59`.                             |
| Fraction  | Optional, from one to nine digits.                                                              |
| Offset    | Optional, `Z` or `±HH:MM` with the hours from `00` to `23` and the minutes from `00` to `59`.   |
| Instant   | Shifted to UTC, between `0001-01-01T00:00:00Z` and `9999-12-31T23:59:59.999999999Z`.            |

A date-time without an offset is read as UTC. So `9999-12-31T23:59:59Z` matches, while `9999-12-31T22:00:00-05:00`
does not, because in UTC it falls in the year 10000. The space form follows the same rules, and only one separator is
accepted, so `2026-09-14  09:00:00` (two spaces) and `2026-09-1409:00:00` (none) are refused. In a filter, a space ends
an unquoted value, so a client quotes the space form: `created_at=ge="2026-09-14 09:00:00"`.

### Sorting

The `sort` parameter is a comma-separated list of fields, where a leading minus marks descending order, following the
JSON:API convention. `Criteria::sort()` returns the effective `Sort`: the client sort when present, validated so every
field is declared `sortable`, otherwise the schema `defaultSort`. An order by an undeclared field raises
`SortFieldNotAllowed`, and a malformed expression raises `SortExpressionIsInvalid`.

A client sort names each field once and carries at most 10 fields, so the SQL it renders is bounded. A repeated field,
in the same direction or in the opposite one, and a sort above the maximum raise `SortExpressionIsInvalid`. Replace the
maximum with `maxSortFields`, which raises `SortFieldLimitIsNegative` for a maximum below 0. The `defaultSort` and the
`tieBreaker` belong to the endpoint and do not count.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Direction;
use TinyBlocks\HttpQuery\Offset\Criteria;

# sort=-created_at,id  ->  the effective Sort, ordered as requested.
/** @var Criteria $criteria */
foreach ($criteria->sort()->orders() as $order) {
    $order->field();                               # 'created_at' then 'id'.
    $order->direction() === Direction::DESCENDING; # true then false.
    $order->direction()->sqlKeyword();             # 'DESC' then 'ASC'.
    $order->direction()->seekOperator();           # '<' then '>'.
}
```

`Direction::sqlKeyword` returns the SQL keyword ordering a column (`ASC` or `DESC`), and `Direction::seekOperator`
returns the strict comparison that seeks past a cursor (`>` or `<`). A consumer rendering its own SQL reads both from
the enum instead of mapping the direction itself.

A keyset page is deterministic only when the sort is a total order, so its last key must be a unique field. `tieBreaker`
declares that field once on the schema, and the effective sort is then completed by it:

| Effective sort before completion       | Effective sort after `tieBreaker(field: 'id')` |
|----------------------------------------|------------------------------------------------|
| `-created_at` (client or default sort) | `-created_at,-id`, in the last order direction |
| `-created_at,name`                     | `-created_at,name,id`                          |
| `id,-name` (already orders by `id`)    | `id,-name`, unchanged                          |
| empty (no client and no default sort)  | `id`, ascending                                |

The client may order by the tie-breaker field without it being declared `sortable`. Every other field still needs
`sortable`. Only the effective sort, and therefore the cursor keys, gains the field: by default the `sort` echoed in the
navigation links stays exactly as the client sent it. With a tie-breaker declared, the effective sort is never empty, so
`Cursor\Criteria::keyset` never raises `SortIsRequired`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->sortable(fields: ['created_at', 'name'])
    ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
    ->tieBreaker(field: 'id');

# sort=-created_at  ->  the effective Sort -created_at,-id, the links still carry sort=-created_at.
```

The field follows the sort expression grammar of a single ascending field, so an empty field, a field starting with a
minus, or a field carrying reserved characters raises `SortExpressionIsInvalid` when it is declared. A `cursorKey`
declared for the tie-breaker field still checks every incoming cursor value of it.

When the links must carry the order the store applies, `echoTieBreaker` opts in to echoing the submitted sort completed
by the tie-breaker. Every navigation link, the `self` link included, then carries the completed sort, for an offset page
and for a cursor page alike. A request carrying no sort still renders links without one, and a submitted sort that
already orders by the tie-breaker field is echoed unchanged. Without the option the links keep the sort exactly as sent.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->sortable(fields: ['created_at'])
    ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
    ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
    ->tieBreaker(field: 'id')
    ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'))
    ->echoTieBreaker();

# GET /v1/clients?sort=created_at      ->  links.self: /v1/clients?sort=created_at,id&page[size]=20
# GET /v1/clients?sort=created_at,-id  ->  links.self: /v1/clients?sort=created_at,-id&page[size]=20
# GET /v1/clients                      ->  links.self: /v1/clients?page[size]=20
```

### Offset pagination

`Offset\Criteria::page` builds an `Offset\Page` from the total element count and the items of the current page. The page
derives the offset and the total pages from the request, so the consumer never builds the pagination itself. The items
are any `iterable`, and `items()` returns them as a `Collection`.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

# GET /v1/orders?page[number]=3&page[size]=20
/** @var ServerRequestInterface $request */
$criteria = Criteria::fromQuery(schema: Schema::create(), request: $request);

/** @var iterable<mixed> $items */
$page = $criteria->page(total: 480, items: $items);

$page->hasNext();     # true
$page->metadata();    # The JSON:API meta contents.
$page->totalPages();  # 24
```

The page number runs from `1` up to a ceiling that depends on the page size: the last page whose zero-based offset
stays below `PHP_INT_MAX`, that is `intdiv(PHP_INT_MAX - 1, size) + 1`. With the default size of 20 the ceiling is
`461168601842738791`, and with a size of 1 it is `PHP_INT_MAX` itself. A page number above the ceiling raises
`PageNumberOutOfRange`, the same exception as a page number below 1, so `page[number]=9223372036854775807` or
`page[number]=99999999999999999999` is refused before any offset is computed. On the offset side,
`Offset\Pagination::fromOffset` refuses an offset equal to `PHP_INT_MAX` with `OffsetOutOfRange`, so the page number
derived back from any accepted offset also fits in an `int`. Every navigation target, the last page included, stays
within the ceiling, and the total pages are computed in integer arithmetic.

Use `Offset\Criteria::slice` instead of `page` when the total is unknown. The consumer fetches one element beyond the
page size, and the `Offset\Slice` trims it and reads its presence as the next-page hint.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

# GET /v1/orders?page[number]=2&page[size]=20
/** @var ServerRequestInterface $request */
$criteria = Criteria::fromQuery(schema: Schema::create(), request: $request);

/** @var iterable<mixed> $items */
$slice = $criteria->slice(items: $items);

$slice->hasNext(); # Inferred from the extra fetched element.
```

### Cursor pagination

Cursor pages are forward-only. `Cursor\Criteria::keyset` pairs the effective sort with the cursor view, exposing the
seek inputs the consumer needs before fetching: the page size, the orders, and the incoming cursor key values keyed by
sort field. A keyset needs a deterministic order, so the schema must declare a `defaultSort` or a `tieBreaker`, or the
client must sort, otherwise `keyset` raises `SortIsRequired`. The last field of that order must be unique, or rows tied
on every key are skipped between two pages, so declare a `tieBreaker` unless every permitted sort already ends with a
unique field. A `Token` is an opaque, URI-safe value wrapping the
last-seen ordering key values, encoded as URL-safe base64.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->sortable(fields: ['created_at', 'id']);

# GET /v1/orders?sort=-created_at,id&page[cursor]=WyI1NGIzNGEzNiIsWyIyMDI2LTAxLTI5VDE0OjEwOjAwWiIsNDgyMl1d&page[size]=20
/** @var ServerRequestInterface $request */
$keyset = Criteria::fromQuery(schema: $schema, request: $request)->keyset();

$keyset->limit()->toInteger();  # The page size, 20.
$keyset->orders();              # The list<Order> the seek is ordered by.
$keyset->cursor();              # ['created_at' => ..., 'id' => ...], null per field on the first page.
$keyset->hasCursor();           # False on the first page, true when the request follows a cursor.
```

A key value may be null when the sort column is nullable. `hasCursor` tells that case from the first page, where every
key value is null because there is no cursor.

The seek inputs feed the store query. The consumer fetches one element beyond the page size and hands the rows to
`page`, which trims the extra element and reads its presence as the next-page hint. The ordering keys default to the
sort fields read from each array-shaped row, so the cursor keys come from the source rows. Pass an explicit `keysOf` to
extract them differently.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Keyset;

/** @var Keyset $keyset */
/** @var iterable<array{id: int, created_at: string}> $items */
$cursorPage = $keyset->page(items: $items);

$cursorPage->next();    # The Cursor\Pagination for the next page, or null.
$cursorPage->hasNext(); # Inferred from the extra fetched element.
```

`map` projects the items for rendering while preserving the cursor, so raw rows drive the ordering keys and a view is
rendered from the same page.

```php
$cursorPage->map(transformation: static fn(array $row): array => ['id' => $row['id']]);
```

An invalid cursor token raises `CursorIsInvalid` when it is decoded. Its message never carries the token, since the
token encodes the ordering key values of the last row, a client name among them when the listing is sorted by name.

The next cursor of a keyset page is bound to the effective sort of the request that produced it. The token carries a
short signature of that sort, and a token sent with another sort raises `CursorIsInvalid` instead of continuing at an
unrelated row. The signature only detects a mistaken reuse. It is not a secret and does not authenticate the token. A
token without a signature is accepted under any sort with as many fields as it has keys. Those are the tokens issued by
releases up to 3.4.0, the ones of a [change feed](#polling-a-change-feed), and the ones built with `Token::fromKeys`.
Bind the last ones by hand with `Token::boundTo(sort: ...)`.

A cursor token round-trips through the client, so its values are untrusted input. `cursorKey` declares the `ValueKind`
every cursor value of a field must match, and `Criteria::fromQuery` then raises `CursorIsInvalid` for a token whose
value for that field does not match, before the value reaches the store. A forged identifier is refused at parse
instead of failing inside a `UUID_TO_BIN` binding.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->sortable(fields: ['created_at', 'id'])
    ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
    ->defaultSort(sort: Sort::fromExpression(expression: '-created_at,-id'));
```

A field without a declared kind is not checked, and an absent cursor or a null value carries no key, so it always
passes. The kind describes the value as the cursor carries it, which is the form read from the source rows, not the
form a client sends in a filter. A `ValueKind::DATETIME` key matches the stored SQL form as the rows hold it, such as
`2026-01-15 10:30:00.000000`, as well as `2026-01-15T10:30:00Z`, so cursors already handed out with either form stay
valid once the key is declared.

A value that breaks its declared kind raises `CursorIsInvalid` carrying the rejected cursor key and the kind it must
match: `field()` returns the cursor key and `valueKind()` the kind, so a consumer maps one case differently without
reading the message, which stays `Cursor token does not match the <kind> kind for cursor key <field>.`. Both accessors
return `null` when the token fails for another reason, such as a token that cannot be decoded. A `ValueKind::DATETIME`
value outside the years 0001 to 9999, or one that is not a date-time at all, is rejected this way.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->sortable(fields: ['created_at'])
    ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
    ->cursorKey(field: 'created_at', valueKind: ValueKind::DATETIME)
    ->tieBreaker(field: 'id');

try {
    /** @var ServerRequestInterface $request */
    $criteria = Criteria::fromQuery(schema: $schema, request: $request);
} catch (CursorIsInvalid $invalid) {
    $invalid->field();                             # 'created_at', or null when the token is not decodable.
    $invalid->valueKind() === ValueKind::DATETIME; # true for a forged or out-of-range timestamp.
}
```

### Polling a change feed

A change feed lists the rows of a collection ordered by the moment they last changed and then by identifier, and a
consumer polls it with the cursor of its previous poll. A page of a listing ends with no next cursor, while a feed never
ends, so every poll must return a cursor. That cursor cannot be simply the last row either. A row is stamped before its
transaction commits, so it can become visible after a later row was already read, and a consumer waiting at the last row
would never receive it.

`Cursor\ChangeFeed` returns the cursor of the next poll. It is configured with the overlap, a `Duration` from
[tiny-blocks/time](https://github.com/tiny-blocks/time), and with an identifier ordered before every identifier of the
feed. The overlap start is the moment of the read minus the overlap.

| Page read                                              | The next poll continues                     |
|--------------------------------------------------------|---------------------------------------------|
| Full                                                   | After its last row.                         |
| Partial, its last row changed before the overlap start | After its last row.                         |
| Partial, its last row changed at or after it           | At the overlap start, that moment included. |
| Empty                                                  | At the overlap start, that moment included. |

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\ChangeFeed;
use TinyBlocks\HttpQuery\Limit;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Instant;

$changeFeed = ChangeFeed::from(
    overlap: Duration::fromMinutes(minutes: 2),
    lowestId: '00000000-0000-0000-0000-000000000000'
);

# Take the moment before the rows are read, from the clock that stamps them when possible.
$readAt = Instant::fromString(value: '2026-01-15T10:32:00+00:00');

# The rows the store returned, ordered by changed_at and id, both ascending.
$rows = [
    ['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e01', 'changed_at' => '2026-01-15 10:29:00.000000'],
    ['id' => '0198b2f4-1c3a-7d10-8a4e-3f2b5c6d7e02', 'changed_at' => '2026-01-15 10:31:30.000000']
];

$cursor = $changeFeed->cursorAfter(
    items: $rows,
    limit: Limit::of(size: 100),
    keysOf: static fn(array $row): array => [$row['changed_at'], $row['id']],
    readAt: $readAt
);

$cursor->toArray();  # ['2026-01-15 10:30:00.000000', '00000000-0000-0000-0000-000000000000']
$cursor->toString(); # The opaque token to return with the rows.
```

The returned `Token` carries the moment of the change and the identifier, in this order. The keys of a row are kept as
`keysOf` returns them, and the overlap start is written as `Y-m-d H:i:s.u` in UTC. The token comes back like any other
cursor, so an endpoint whose default sort is `changed_at,id` reads it through `Criteria::fromQuery` and renders the seek
with `SeekClause`. The first poll carries no cursor and reads the feed from its beginning. An endpoint that receives the
token in another parameter validates it with the same schema:

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

$schema = Schema::create()
    ->cursorKey(field: 'id', valueKind: ValueKind::UUID)
    ->cursorKey(field: 'changed_at', valueKind: ValueKind::DATETIME);

/** @var string $after The token received, empty on the first poll. */
$cursor = $schema->cursorFor(
    sort: Sort::fromExpression(expression: 'changed_at,id'),
    cursor: Token::from(token: $after)
);

$cursor->keyedBy(fields: ['changed_at', 'id']); # Null for both fields on the first poll.
```

The contract of the feed, which belongs in the documentation of the endpoint:

* **A consumer receives repeated rows and must discard them.** Every poll that reaches the end of the feed goes back to
  the overlap start, so the rows changed since then are delivered again. The identifier together with the moment of the
  change tells a repeated row from a new change of the same row.
* **A consumer that receives a full page polls again at once.** The cursor of a full page has no overlap, so the
  protection against late rows comes only from the partial page that ends the read. A consumer that stops after a full
  page and returns once the overlap has passed misses the rows committed late behind that page.
* **The overlap must outlast the longest transaction that writes to the feed,** plus the time a consumer takes to read
  the full pages up to the partial one, plus any difference between the clock that stamps the rows and the one that gives
  `readAt`. A row that falls outside it is missed.

### Building the store query

The library decides what to fetch and hands the consumer typed SQL fragments to apply against its own store. It builds
no statement: the `SELECT`, the `FROM`, the joins, the `LIMIT`, and the dialect stay with the consumer (or its query
builder). Every fragment is a `Clause\SqlClause` exposing `sql()`, `parameters()`, and `isEmpty()`, so the consumer
programs the `WHERE` assembly against one abstraction.

`Clause\FilterColumns` maps each queryable field to its column. It is an immutable fluent builder, with `plain`,
`boolean`, and `wrapped` shortcuts, and `with` for a custom `FilterColumn`. The same mapping feeds the filter, the seek,
and the sort.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Clause\SeekClause;
use TinyBlocks\HttpQuery\Clause\SortClause;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Cursor\Keyset;

/** @var Keyset $keyset */
/** @var list<Comparison> $comparisons The validated comparisons read from Criteria::comparisons(). */
$columns = FilterColumns::create()
    ->plain(field: 'status', column: 'pay.status')
    ->plain(field: 'created_at', column: 'pay.created_at')
    ->wrapped(field: 'id', column: 'pay.id', binding: 'UUID_TO_BIN(%s)');

# Filters renders the comparisons, SeekClause renders the keyset predicate, both SqlClause.
$predicate = Every::of(
    Filters::from(columns: $columns, comparisons: $comparisons),
    SeekClause::from(keyset: $keyset, columns: $columns)
);

$sort = SortClause::from(orders: $keyset->orders(), columns: $columns);
$limit = $keyset->limit()->plusOne();

$whereTemplate = ' WHERE %s';
$queryTemplate = '%s%s ORDER BY %s LIMIT %d';

$where = $predicate->isEmpty() ? '' : sprintf($whereTemplate, $predicate->sql());
$sql = sprintf($queryTemplate, $base, $where, $sort->sql(), $limit->toInteger());
# Bind $predicate->parameters() and run $sql against your store.
```

`Clause\Every::of` combines several `SqlClause` predicates, dropping the empty ones, joining the rest with `AND`, and
merging their parameters. It is itself a `SqlClause`, so a consumer-owned predicate drops into the same combination by
implementing `SqlClause`. A predicate of your own that carries a top-level `OR` brings its own parentheses.

Every placeholder of the combination is unique. When a clause binds a name an earlier clause already bound, `Every`
replaces it by a free one in the SQL and in the parameters of the later clause. A tenant scope and a client filter then
keep a value each, whatever the order:

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Clause\Every;
use TinyBlocks\HttpQuery\Clause\FilterColumns;
use TinyBlocks\HttpQuery\Clause\Filters;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

$columns = FilterColumns::create()
    ->plain(field: 'status', column: 'pay.status')
    ->plain(field: 'tenant', column: 'pay.tenant');

$scope = [Comparison::of(field: 'tenant', values: ['acme'], operator: Operator::EQUAL)];
$client = [Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL)];

$predicate = Every::of(
    Filters::from(columns: $columns, comparisons: $scope),
    Filters::from(columns: $columns, comparisons: $client)
);

$predicate->sql();        # pay.tenant = :filter_0 AND pay.status = :filter_0_1
$predicate->parameters(); # ['filter_0' => 'acme', 'filter_0_1' => 'paid']
```

Placeholders are never named after a field, so a field such as `paid.at` or `created-at` is safe.
The built-in clauses never repeat a name in one statement, so native prepared statements work. The names may change
between releases: bind `parameters()` as it is instead of reading a name from it. A clause of your own is rewritten the
same way, so do not write one of its placeholder names, colon included, inside a string literal.

`SeekClause` follows the position of a null in the order of the database, so a nullable sort column neither repeats nor
loses rows. For `-paid_at,id` it renders:

```sql
((pay.paid_at < :seek_0 OR pay.paid_at IS NULL) OR (pay.paid_at = :seek_1 AND pay.id > :seek_2))
```

| Database                           | A null is   | Factory                        |
|------------------------------------|-------------|--------------------------------|
| MySQL, MariaDB, SQLite, SQL Server | The lowest  | `SeekClause::from`             |
| PostgreSQL, Oracle                 | The highest | `SeekClause::withNullsHighest` |

The two factories take the same arguments and differ only for a sort column that holds nulls. When no sort column is
nullable, both select the same rows on every database, and the choice is about the shape of the predicate: on SQLite, a
descending sort seeks the index with `withNullsHighest`, which renders no `IS NULL` for it, and walks the index from its
end with `from`. MySQL seeks the index with either.

`Filters::from` renders a flat list of comparisons joined with `AND`, which fits the default conjunction-only contract.
When the schema calls `allowDisjunction`, the filter may be an OR group or a nested group, so the consumer renders the
full tree with `Filters::fromTree(filter: $criteria->filter(), columns: $columns)` instead. It walks the tree, joins
each group by its own connective, wraps every group in parentheses, and threads the placeholder offsets across the whole
tree.

`Limit` is the page size value object. `plus` raises it by an amount and `plusOne` raises it by one, the extra row a
keyset page fetches to detect a next page. `toInteger` reads the value back.

`Filters::from` renders each comparison with the built-in operator mapping (`==`, `!=`, `=in=`, `=out=`, `=lt=`, `=gt=`,
`=le=`, `=ge=`, `=sw=`). To render a shape the built-in mapping does not cover, pass a `Clause\OperatorRenderer`. The
first renderer that `supports` a comparison's operator renders it, otherwise the built-in mapping does.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Clause\FilterColumn;
use TinyBlocks\HttpQuery\Clause\Fragment;
use TinyBlocks\HttpQuery\Clause\OperatorRenderer;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Operator;

final readonly class CaseInsensitiveContains implements OperatorRenderer
{
    public function render(FilterColumn $column, int $offset, Comparison $comparison): Fragment
    {
        $nameTemplate = 'filter_%d';
        $bindingTemplate = $column->binding();
        $containsTemplate = '%%%s%%';
        $predicateTemplate = 'LOWER(%s) LIKE LOWER(%s)';
        $placeholderTemplate = ':%s';

        $name = sprintf($nameTemplate, $offset);
        $bind = sprintf($bindingTemplate, sprintf($placeholderTemplate, $name));

        return Fragment::of(
            sql: sprintf($predicateTemplate, $column->column(), $bind),
            parameters: [$name => sprintf($containsTemplate, $comparison->firstValue())]
        );
    }

    public function supports(Operator $operator): bool
    {
        return $operator === Operator::EQUAL;
    }
}

# The renderers are variadic, so the call stays positional:
# Filters::from($columns, $comparisons, new CaseInsensitiveContains());
```

A custom renderer reuses an existing RSQL operator token (the grammar the `Scanner` accepts is fixed), so a comparison
the parser already produces is rendered differently. It does not add a new token to the filter grammar.

### Rendering navigation links

`toResponse` renders a result as a JSON:API response in one call. It builds the body from the data, the meta, and the
navigation links, and folds the same relations into an RFC 8288 `Link` header. It returns a PSR-7 `ResponseInterface`.
The submitted filter and sort are preserved in every URI, and the `self` link is built from the page's own current
pagination, so an offset page renders an offset `self` and a cursor page renders a cursor `self`.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()
    ->sortable(fields: ['created_at', 'id'])
    ->filterable(field: 'status', operators: [Operator::EQUAL]);

# GET /v1/orders?filter=status==paid&sort=-created_at,id&page[number]=3&page[size]=20
/** @var ServerRequestInterface $request */
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

/** @var iterable<mixed> $items */
$response = $criteria->page(total: 480, items: $items)->toResponse(baseUri: '/v1/orders');
```

The body carries the data, the meta, and the links, with the filter and the sort preserved in every URI. The two
approaches return different shapes, shown below.

An **offset** page exposes the full window (`total`, `total_pages`, `current_page`, `has_previous`) and a link for every
relation:

```json
{
    "data": [
        {
            "id": 4821,
            "status": "paid",
            "total": 12990,
            "created_at": "2026-01-29T14:05:00Z"
        },
        {
            "id": 4820,
            "status": "paid",
            "total": 8400,
            "created_at": "2026-01-29T13:51:00Z"
        }
    ],
    "meta": {
        "total": 480,
        "per_page": 20,
        "total_pages": 24,
        "current_page": 3,
        "has_next": true,
        "has_previous": true
    },
    "links": {
        "self": "/v1/orders?filter=status==paid&sort=-created_at,id&page[number]=3&page[size]=20",
        "first": "/v1/orders?filter=status==paid&sort=-created_at,id&page[number]=1&page[size]=20",
        "prev": "/v1/orders?filter=status==paid&sort=-created_at,id&page[number]=2&page[size]=20",
        "next": "/v1/orders?filter=status==paid&sort=-created_at,id&page[number]=4&page[size]=20",
        "last": "/v1/orders?filter=status==paid&sort=-created_at,id&page[number]=24&page[size]=20"
    }
}
```

```text
Link: </v1/orders?filter=status==paid&sort=-created_at,id&page[number]=3&page[size]=20>; rel="self",
      </v1/orders?filter=status==paid&sort=-created_at,id&page[number]=1&page[size]=20>; rel="first",
      </v1/orders?filter=status==paid&sort=-created_at,id&page[number]=2&page[size]=20>; rel="prev",
      </v1/orders?filter=status==paid&sort=-created_at,id&page[number]=4&page[size]=20>; rel="next",
      </v1/orders?filter=status==paid&sort=-created_at,id&page[number]=24&page[size]=20>; rel="last"
```

A **cursor** page is forward-only: `meta` carries only `has_next` and `per_page`, and `links` only `self` and `next`.
For `GET /v1/orders?filter=status==paid&sort=-created_at,id&page[cursor]=WyI1NGIzNGEzNiIsWyIyMDI2LTAxLTI5VDE0OjEwOjAwWiIsNDgyMl1d&page[size]=20`:

```json
{
    "data": [
        {
            "id": 4821,
            "status": "paid",
            "total": 12990,
            "created_at": "2026-01-29T14:05:00Z"
        },
        {
            "id": 4820,
            "status": "paid",
            "total": 8400,
            "created_at": "2026-01-29T13:51:00Z"
        }
    ],
    "meta": {
        "per_page": 20,
        "has_next": true
    },
    "links": {
        "self": "/v1/orders?filter=status==paid&sort=-created_at,id&page[cursor]=WyI1NGIzNGEzNiIsWyIyMDI2LTAxLTI5VDE0OjEwOjAwWiIsNDgyMl1d&page[size]=20",
        "next": "/v1/orders?filter=status==paid&sort=-created_at,id&page[cursor]=WyI1NGIzNGEzNiIsWyIyMDI2LTAxLTI5VDEzOjUxOjAwWiIsNDgyMF1d&page[size]=20"
    }
}
```

```text
Link: </v1/orders?filter=status==paid&sort=-created_at,id&page[cursor]=WyI1NGIzNGEzNiIsWyIyMDI2LTAxLTI5VDE0OjEwOjAwWiIsNDgyMl1d&page[size]=20>; rel="self",
      </v1/orders?filter=status==paid&sort=-created_at,id&page[cursor]=WyI1NGIzNGEzNiIsWyIyMDI2LTAxLTI5VDEzOjUxOjAwWiIsNDgyMF1d&page[size]=20>; rel="next"
```

The `links` keys are the canonical JSON:API relations, in the semantic order below. Unavailable relations are omitted,
so the first offset page carries no `prev` and the last carries no `next`, and an `Offset\Slice` omits `last` (it has no
total).

| Relation | Meaning            |
|----------|--------------------|
| `self`   | The current page.  |
| `first`  | The first page.    |
| `prev`   | The previous page. |
| `next`   | The next page.     |
| `last`   | The last page.     |

#### Adding your own meta contents

A page derives its own `meta` from the pagination. When the endpoint owns a counter the page cannot derive, an unread
total for example, `withMetadata` returns a copy carrying it. The value renders inside `meta`, so the response keeps the
single JSON:API envelope and the RFC 8288 `Link` header. Both pagination approaches expose it.

```php
<?php

declare(strict_types=1);

use TinyBlocks\HttpQuery\Cursor\Keyset;

/** @var Keyset $keyset */
/** @var iterable<array{id: int, created_at: string}> $items */
$response = $keyset->page(items: $items)
    ->withMetadata(metadata: ['unread_count' => 7])
    ->toResponse(baseUri: '/v1/notifications');
```

```json
{
    "meta": {
        "per_page": 20,
        "has_next": true,
        "unread_count": 7
    }
}
```

The pagination entries come first, and the supplied ones follow in the order they were given. A supplied key that
repeats a pagination key is discarded, so `withMetadata(metadata: ['per_page' => 99])` leaves `per_page` on the real
page size. Calling it more than once accumulates.

### Preserving other query parameters

An endpoint often bounds its collection with query parameters outside `filter`, `sort`, and `page`, a time window for
example. Declare their names with `preserving` on the schema. The criteria read each declared parameter from the
request, and every link, in the body and in the `Link` header, carries it as the request sent it, between the sort and
the pagination. Following a link then keeps the window. A declared parameter the request omits is left out, an
undeclared one is never copied, and without the declaration the links stay as they were.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

$schema = Schema::create()->preserving(parameters: ['from', 'to']);

# GET /v1/availability-overrides?from=2026-10-01T00:00:00Z&to=2026-10-31T23:59:59Z&page[size]=20
/** @var ServerRequestInterface $request */
$criteria = Criteria::fromQuery(schema: $schema, request: $request);

/** @var iterable<mixed> $items */
$response = $criteria->page(items: $items, total: 45)->toResponse(baseUri: '/v1/availability-overrides');
```

```json
{
    "links": {
        "self": "/v1/availability-overrides?from=2026-10-01T00%3A00%3A00Z&to=2026-10-31T23%3A59%3A59Z&page[number]=1&page[size]=20",
        "first": "/v1/availability-overrides?from=2026-10-01T00%3A00%3A00Z&to=2026-10-31T23%3A59%3A59Z&page[number]=1&page[size]=20",
        "next": "/v1/availability-overrides?from=2026-10-01T00%3A00%3A00Z&to=2026-10-31T23%3A59%3A59Z&page[number]=2&page[size]=20",
        "last": "/v1/availability-overrides?from=2026-10-01T00%3A00%3A00Z&to=2026-10-31T23%3A59%3A59Z&page[number]=3&page[size]=20"
    }
}
```

A cursor page preserves them the same way, so the `next` link of a waitlist scoped by a released slot keeps the slot:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Cursor\Criteria;
use TinyBlocks\HttpQuery\Schema;
use TinyBlocks\HttpQuery\Sort;

$schema = Schema::create()
    ->sortable(fields: ['created_at', 'id'])
    ->preserving(parameters: ['slot_start_time', 'slot_end_time'])
    ->defaultSort(sort: Sort::fromExpression(expression: 'created_at,id'));

# GET /v1/eligible-waitlist-entries?slot_start_time=2026-10-14T10:00:00Z&slot_end_time=2026-10-14T11:00:00Z&page[size]=1
/** @var ServerRequestInterface $request */
$keyset = Criteria::fromQuery(schema: $schema, request: $request)->keyset();

# links.next: /v1/eligible-waitlist-entries?slot_start_time=2026-10-14T10%3A00%3A00Z
#             &slot_end_time=2026-10-14T11%3A00%3A00Z&page[cursor]=...&page[size]=1
/** @var iterable<array{id: string, created_at: string}> $items */
$response = $keyset->page(items: $items)->toResponse(baseUri: '/v1/eligible-waitlist-entries');
```

| Rule          | Behavior                                                                                          |
|---------------|---------------------------------------------------------------------------------------------------|
| Encoding      | Every name, key, and value is percent-encoded, so `:` renders as `%3A` and `+` as `%2B`.          |
| Brackets      | Declaring `window` carries `window[from]` and `window[to]` under literal bracketed keys.          |
| Names         | Empty, bracketed, `filter`, `sort`, and `page` raise `PreservedParameterIsInvalid` when declared. |
| Values        | A value other than a string or a nested array of strings raises `PreservedParameterIsInvalid`.    |
| Links by hand | `Links::from` and the page factories take an optional `PreservedParameters`.                      |

### Handling failures

Every exception of the library implements `Exceptions\HttpQueryException`, and its code tells who is at fault. A request
that breaks the contract carries the code `400`, so a handler that maps the code of an exception to the response status
answers `400 Bad Request` by itself. A mistake in the code of the endpoint carries `0`, so the same handler answers
`500`.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\HttpQuery\Exceptions\HttpQueryException;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Schema;

try {
    /** @var ServerRequestInterface $request */
    $criteria = Criteria::fromQuery(schema: Schema::create(), request: $request);
} catch (HttpQueryException $failure) {
    $failure->getCode();    # 400, the request is at fault.
    $failure->getMessage(); # 'Sort field <name> is not allowed.' for a request carrying sort=name.
}
```

| Exception                                                | Code                                    |
|----------------------------------------------------------|-----------------------------------------|
| `FilterExpressionIsInvalid`, `FilterShapeNotSupported`   | `400`                                   |
| `FilterFieldNotAllowed`, `FilterOperatorNotAllowed`      | `400`                                   |
| `FilterValueNotAllowed`, `SortFieldNotAllowed`           | `400`                                   |
| `CursorIsInvalid`, `PageParameterIsInvalid`              | `400`                                   |
| `PageSizeOutOfRange`, `PageNumberOutOfRange`             | `400` from a request, `0` from the code |
| `SortExpressionIsInvalid`, `PreservedParameterIsInvalid` | `400` from a request, `0` from the code |
| `SortIsRequired`, `FilterColumnNotMapped`                | `0`                                     |
| `OffsetOutOfRange`, `TotalIsNegative`                    | `0`                                     |
| `SortFieldLimitIsNegative`                               | `0`                                     |

## FAQ

### 01. Why does the library never touch a data store?

The query of a collection has two halves: deciding what to fetch, and fetching it. This library owns only the first
half. It parses the request into typed specifications and renders the response navigation, leaving the consumer free to
apply the specifications to any store, SQL, a document database, or an in-memory list. Keeping the store out makes every
operation pure value-object math and keeps the library framework- and database-agnostic.

### 02. Why is the query validated at parse instead of by the consumer?

A filter or a sort enters the system at parse, so that is where it is validated. The endpoint declares the contract once
on the `Schema`, and `Criteria::fromQuery` returns an already-validated result. The consumer reads `comparisons()` and
`sort()` without flattening a tree, enforcing an allowlist, or rendering an expression. A request outside the contract
fails at the boundary with a dedicated `HttpQueryException`, never reaching the store.

### 03. Why RSQL for filtering instead of ad-hoc query parameters?

RSQL is a small, URI-safe grammar with a published reference, so the filter survives a query string without encoding and
the same expression reads the same on the client and the server. The library is conjunction-only for the consumer: a
single comparison or an AND group of comparisons flattens into the `list<Comparison>` the consumer applies. An OR group,
or a group nested inside another group, is rejected as an unsupported shape.

> Zdenek Jirutka, *RSQL / FIQL parser*.

### 04. Why are the two pagination approaches split into separate contexts?

The pagination approach is a fixed decision of the endpoint, not a runtime property of a request. A single specification
that infers the approach at runtime renders an inconsistent `self` link: the first page of a cursor feed would carry an
offset-style `self` while its `next` is cursor-style. Splitting the API into a `Cursor` context and an `Offset` context,
each complete and approach-only, with the common building blocks at the root, makes every `self` link consistent with
the page's own approach.

### 05. How does the library help guard against injection?

Field and operator names are validated against the `Schema` allowlist while parsing, so only declared identifiers ever
reach your store. The SQL fragments carry only the columns you mapped and named placeholders, never a value of the
request, and the values are returned apart for you to bind as parameters. A cursor token is decoded only as a list of
scalar values, and a value whose field declares a `cursorKey` kind must match it. Any unsafe character in the filter
and sort echoed into the `links` object and the `Link` header is percent-encoded. Binding the values is still your
responsibility.

## License

Http Query is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
