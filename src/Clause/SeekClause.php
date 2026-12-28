<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Clause;

use TinyBlocks\HttpQuery\Cursor\Keyset;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\FilterColumnNotMapped;
use TinyBlocks\HttpQuery\Internal\Clause\NullOrder;
use TinyBlocks\HttpQuery\Internal\Clause\SeekPredicate;

/**
 * Seek predicate assembled from a keyset cursor mapped onto its columns.
 *
 * <p>A database orders a null either as the lowest value or as the highest one, and the predicate must follow
 * the same order. Otherwise a page anchored on a null key repeats or loses rows.</p>
 *
 * <p>A floating point key is bound as the shortest text that reads back as the same number, and a boolean one as
 * the text 1 or 0. MySQL compares a <code>FLOAT</code> column with less precision than it reads, so map such a
 * column to <code>CAST(price AS DOUBLE)</code>, and select the same expression.</p>
 */
final readonly class SeekClause implements SqlClause
{
    private function __construct(private string $sql, private array $parameters)
    {
    }

    /**
     * Assembles the seek predicate for a database that orders a null as the lowest value.
     *
     * <p>MySQL, MariaDB, SQLite, and SQL Server order a null this way: first when ascending, last when
     * descending. The predicate is empty on the first page, when the request carries no cursor. From the
     * second page on, it selects the rows ordered beyond the cursor: the ones beyond its first key, or tied
     * on that key and beyond the next one, and so on.</p>
     *
     * @param Keyset $keyset The cursor view carrying the effective orders and the incoming cursor.
     * @param FilterColumns $columns The column each ordered field maps to.
     * @return SeekClause The predicate selecting the rows beyond the cursor.
     * @throws CursorIsInvalid If the cursor is not one value per sort order or was issued for another sort.
     * @throws FilterColumnNotMapped If an ordered field is absent from the columns.
     */
    public static function from(Keyset $keyset, FilterColumns $columns): SeekClause
    {
        $fragment = SeekPredicate::from(
            keyset: $keyset,
            columns: $columns,
            nullOrder: NullOrder::LOWEST
        )->toFragment();

        return new SeekClause(sql: $fragment->sql(), parameters: $fragment->parameters());
    }

    /**
     * Assembles the seek predicate for a database that orders a null as the highest value.
     *
     * <p>PostgreSQL and Oracle order a null this way: last when ascending, first when descending. Everything
     * else is as in {@see SeekClause::from()}. The two differ only for a sort column that holds nulls.</p>
     *
     * @param Keyset $keyset The cursor view carrying the effective orders and the incoming cursor.
     * @param FilterColumns $columns The column each ordered field maps to.
     * @return SeekClause The predicate selecting the rows beyond the cursor.
     * @throws CursorIsInvalid If the cursor is not one value per sort order or was issued for another sort.
     * @throws FilterColumnNotMapped If an ordered field is absent from the columns.
     */
    public static function withNullsHighest(Keyset $keyset, FilterColumns $columns): SeekClause
    {
        $fragment = SeekPredicate::from(
            keyset: $keyset,
            columns: $columns,
            nullOrder: NullOrder::HIGHEST
        )->toFragment();

        return new SeekClause(sql: $fragment->sql(), parameters: $fragment->parameters());
    }

    /**
     * Returns the predicate selecting the rows beyond the cursor.
     *
     * @return string The predicate selecting the rows beyond the cursor.
     */
    public function sql(): string
    {
        return $this->sql;
    }

    public function isEmpty(): bool
    {
        return $this->sql === '';
    }

    /**
     * Returns the cursor key values bound to the predicate placeholders.
     *
     * @return array<string, mixed> The cursor key values, with a floating point or a boolean one as text.
     */
    public function parameters(): array
    {
        return $this->parameters;
    }
}
