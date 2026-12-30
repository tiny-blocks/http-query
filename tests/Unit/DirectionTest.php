<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\HttpQuery\Direction;

final class DirectionTest extends TestCase
{
    #[DataProvider('directionCases')]
    public function testFromWhenTokenGivenThenResolvesToCase(string $token, Direction $direction): void
    {
        /** @Given a canonical token and the direction it maps to */

        /** @When resolving the direction from the token */
        $actual = Direction::from($token);

        /** @Then the resolved direction is the expected case */
        self::assertSame($direction, $actual);
    }

    #[DataProvider('ascendingCases')]
    public function testIsAscendingWhenCaseGivenThenOnlyAscendingIs(
        bool $expected,
        Direction $direction
    ): void {
        /** @Given a sort direction */

        /** @When asking whether the lowest value comes first */
        $actual = $direction->isAscending();

        /** @Then only the ascending direction answers yes */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('directionCases')]
    public function testValueWhenCaseGivenThenExposesCanonicalToken(string $token, Direction $direction): void
    {
        /** @Given a sort direction and its canonical token */

        /** @When reading the backing value */
        $actual = $direction->value;

        /** @Then the value equals the canonical token */
        self::assertSame($token, $actual);
    }

    #[DataProvider('sqlKeywordCases')]
    public function testSqlKeywordWhenCaseGivenThenReturnsTheOrderingKeyword(
        string $keyword,
        Direction $direction
    ): void {
        /** @Given a sort direction and the SQL keyword ordering a column in it */

        /** @When reading the SQL keyword */
        $actual = $direction->sqlKeyword();

        /** @Then the keyword matches the expected ordering */
        self::assertSame($keyword, $actual);
    }

    #[DataProvider('prefixCases')]
    public function testPrefixWhenCaseGivenThenReturnsTheSortExpressionPrefix(
        string $prefix,
        Direction $direction
    ): void {
        /** @Given a sort direction and its sort-expression prefix */

        /** @When reading the prefix */
        $actual = $direction->prefix();

        /** @Then the prefix matches the expected token */
        self::assertSame($prefix, $actual);
    }

    #[DataProvider('seekOperatorCases')]
    public function testSeekOperatorWhenCaseGivenThenReturnsTheStrictComparison(
        string $operator,
        Direction $direction
    ): void {
        /** @Given a sort direction and its strict seek comparison operator */

        /** @When reading the seek operator */
        $actual = $direction->seekOperator();

        /** @Then the operator matches the expected comparison */
        self::assertSame($operator, $actual);
    }

    public static function prefixCases(): array
    {
        return [
            'ASCENDING'  => ['direction' => Direction::ASCENDING, 'prefix' => ''],
            'DESCENDING' => ['direction' => Direction::DESCENDING, 'prefix' => '-']
        ];
    }

    public static function ascendingCases(): array
    {
        return [
            'ASCENDING'  => ['direction' => Direction::ASCENDING, 'expected' => true],
            'DESCENDING' => ['direction' => Direction::DESCENDING, 'expected' => false]
        ];
    }

    public static function directionCases(): array
    {
        return [
            'ASCENDING'  => ['direction' => Direction::ASCENDING, 'token' => 'asc'],
            'DESCENDING' => ['direction' => Direction::DESCENDING, 'token' => 'desc']
        ];
    }

    public static function sqlKeywordCases(): array
    {
        return [
            'ASCENDING'  => ['direction' => Direction::ASCENDING, 'keyword' => 'ASC'],
            'DESCENDING' => ['direction' => Direction::DESCENDING, 'keyword' => 'DESC']
        ];
    }

    public static function seekOperatorCases(): array
    {
        return [
            'ASCENDING'  => ['direction' => Direction::ASCENDING, 'operator' => '>'],
            'DESCENDING' => ['direction' => Direction::DESCENDING, 'operator' => '<']
        ];
    }
}
