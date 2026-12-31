<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Exceptions\FilterValueCountIsInvalid;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

final class ComparisonTest extends TestCase
{
    public function testIsEmptyThenReportsItIsNotEmpty(): void
    {
        /** @Given an equality comparison */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When checking whether it is empty */
        $isEmpty = $comparison->isEmpty();

        /** @Then it reports itself as not empty */
        self::assertFalse($isEmpty);
    }

    public function testFieldThenReturnsTheComparedField(): void
    {
        /** @Given an equality comparison on a field */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When reading the compared field */
        $field = $comparison->field();

        /** @Then it returns the field being compared */
        self::assertSame('status', $field);
    }

    public function testHasFieldWhenFieldMatchesThenIsTrue(): void
    {
        /** @Given an equality comparison on a field */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When asking whether it targets that field */
        $hasField = $comparison->hasField(field: 'status');

        /** @Then it reports that it targets the field */
        self::assertTrue($hasField);
    }

    public function testValuesThenReturnsTheComparedValues(): void
    {
        /** @Given an IN comparison carrying several values */
        $comparison = Comparison::of(field: 'role', values: ['admin', 'user'], operator: Operator::IN);

        /** @When reading the compared values */
        $values = $comparison->values();

        /** @Then it returns the values compared against the field in order */
        self::assertSame(['admin', 'user'], $values);
    }

    public function testHasFieldWhenFieldDiffersThenIsFalse(): void
    {
        /** @Given an equality comparison on a field */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When asking whether it targets another field */
        $hasField = $comparison->hasField(field: 'total');

        /** @Then it reports that it does not target the field */
        self::assertFalse($hasField);
    }

    public function testHasOperatorWhenOperatorMatchesThenIsTrue(): void
    {
        /** @Given an equality comparison */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When asking whether it carries the equality operator */
        $hasOperator = $comparison->hasOperator(operator: Operator::EQUAL);

        /** @Then it reports that it carries the operator */
        self::assertTrue($hasOperator);
    }

    public function testOperatorThenReturnsTheComparisonOperator(): void
    {
        /** @Given an equality comparison */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When reading the comparison operator */
        $operator = $comparison->operator();

        /** @Then it returns the operator the comparison carries */
        self::assertSame(Operator::EQUAL, $operator);
    }

    public function testHasOperatorWhenOperatorDiffersThenIsFalse(): void
    {
        /** @Given an equality comparison */
        $comparison = Comparison::of(field: 'status', values: ['paid'], operator: Operator::EQUAL);

        /** @When asking whether it carries another operator */
        $hasOperator = $comparison->hasOperator(operator: Operator::NOT_EQUAL);

        /** @Then it reports that it does not carry the operator */
        self::assertFalse($hasOperator);
    }

    public function testFirstValueWhenMultipleValuesThenReturnsTheFirst(): void
    {
        /** @Given an IN comparison carrying several values */
        $comparison = Comparison::of(field: 'role', values: ['admin', 'user'], operator: Operator::IN);

        /** @When reading the first compared value */
        $firstValue = $comparison->firstValue();

        /** @Then it returns the first of the compared values */
        self::assertSame('admin', $firstValue);
    }

    #[DataProvider('comparedValues')]
    public function testToExpressionWhenReadFromARequestThenIsTheSameComparison(array $values, Operator $operator): void
    {
        /** @Given a comparison against values that may hold the syntax of a filter */
        $comparison = Comparison::of(field: 'name', values: $values, operator: $operator);

        /** @And an endpoint that filters by the field */
        $schema = Schema::create()->filterable(field: 'name', operators: Operator::cases());

        /** @When the endpoint reads the comparison written as the text of a filter */
        $criteria = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['filter' => $comparison->toExpression()])
        );

        /** @Then it is the same comparison */
        self::assertEquals([$comparison], $criteria->comparisons());
    }

    public function testFirstValueWhenThereIsNoneThenThrowsFilterValueCountIsInvalid(): void
    {
        /** @Given a comparison without values */
        $comparison = Comparison::of(field: 'status', values: [], operator: Operator::IN);

        /** @Then an exception that says how many values there are is raised */
        $this->expectException(FilterValueCountIsInvalid::class);
        $this->expectExceptionMessage('Operator <=in=> takes one value for filter field <status>, but <0> were given.');

        /** @When asking for the first one */
        $comparison->firstValue();
    }

    public static function comparedValues(): array
    {
        return [
            'Plain'           => ['values' => ['paid'], 'operator' => Operator::EQUAL],
            'Empty'           => ['values' => [''], 'operator' => Operator::EQUAL],
            'Comma'           => ['values' => ['paid,name==open'], 'operator' => Operator::EQUAL],
            'Semicolon'       => ['values' => ['paid;name==open'], 'operator' => Operator::NOT_EQUAL],
            'Space'           => ['values' => ['John Smith'], 'operator' => Operator::STARTS_WITH],
            'Word'            => ['values' => ['paid or name==open'], 'operator' => Operator::EQUAL],
            'Apostrophe'      => ['values' => ["o'brien@example.com"], 'operator' => Operator::EQUAL],
            'Double quote'    => ['values' => ['19"'], 'operator' => Operator::EQUAL],
            'Backslash'       => ['values' => ['C:\\"paid"\\'], 'operator' => Operator::EQUAL],
            'Parentheses'     => ['values' => ['(11) 5555-0000'], 'operator' => Operator::EQUAL],
            'Equals sign'     => ['values' => ['dGVzdA=='], 'operator' => Operator::EQUAL],
            'Marks'           => ['values' => ['!~<>'], 'operator' => Operator::EQUAL],
            'Line break'      => ['values' => ["John\r\nSmith\t"], 'operator' => Operator::EQUAL],
            'Several values'  => ['values' => ['paid', 'a,b', "o'brien", ''], 'operator' => Operator::IN],
            'Only one of IN'  => ['values' => ['paid)'], 'operator' => Operator::IN],
            'None of several' => ['values' => ['(paid', 'open;'], 'operator' => Operator::NOT_IN]
        ];
    }
}
