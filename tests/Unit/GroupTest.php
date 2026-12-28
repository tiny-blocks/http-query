<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\HttpQuery\Models\Query;
use TinyBlocks\HttpQuery\Comparison;
use TinyBlocks\HttpQuery\Group;
use TinyBlocks\HttpQuery\LogicalOperator;
use TinyBlocks\HttpQuery\Offset\Criteria;
use TinyBlocks\HttpQuery\Operator;
use TinyBlocks\HttpQuery\Schema;

final class GroupTest extends TestCase
{
    public function testFiltersThenReturnsTheChildFilters(): void
    {
        /** @Given a comparison on one field */
        $first = Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL);

        /** @And a comparison on another field */
        $second = Comparison::of(field: 'b', values: ['2'], operator: Operator::EQUAL);

        /** @And an AND group joining both comparisons */
        $group = Group::of(filters: [$first, $second], operator: LogicalOperator::AND);

        /** @When reading the child filters */
        $filters = $group->filters();

        /** @Then it returns the child filters in order */
        self::assertSame([$first, $second], $filters);
    }

    public function testIsEmptyWhenGroupHasNoChildThenIsEmpty(): void
    {
        /** @Given an empty group */
        $group = Group::none();

        /** @When checking whether it is empty */
        $isEmpty = $group->isEmpty();

        /** @Then it reports itself as empty */
        self::assertTrue($isEmpty);
    }

    public function testIsEmptyWhenGroupHasChildThenIsNotEmpty(): void
    {
        /** @Given a group joining a single comparison */
        $group = Group::of(filters: [
            Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::AND);

        /** @When checking whether it is empty */
        $isEmpty = $group->isEmpty();

        /** @Then it reports itself as not empty */
        self::assertFalse($isEmpty);
    }

    #[DataProvider('groupsOfEmptyChildren')]
    public function testIsEmptyWhenEveryChildIsEmptyThenIsEmpty(Group $group): void
    {
        /** @Given a group whose children carry no constraint, at one or two levels */

        /** @When checking whether it is empty */
        $isEmpty = $group->isEmpty();

        /** @Then it reports itself as empty */
        self::assertTrue($isEmpty);
    }

    public function testOperatorThenReturnsTheLogicalConnective(): void
    {
        /** @Given an AND group joining two comparisons */
        $group = Group::of(filters: [
            Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL),
            Comparison::of(field: 'b', values: ['2'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::AND);

        /** @When reading the logical connective */
        $operator = $group->operator();

        /** @Then it returns the connective joining the children */
        self::assertSame(LogicalOperator::AND, $operator);
    }

    public function testIsEmptyWhenOnlyOneChildIsEmptyThenIsNotEmpty(): void
    {
        /** @Given a group joining an empty child and a comparison */
        $group = Group::of(filters: [
            Group::none(),
            Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::AND);

        /** @When checking whether it is empty */
        $isEmpty = $group->isEmpty();

        /** @Then it reports itself as not empty */
        self::assertFalse($isEmpty);
    }

    #[DataProvider('groupsOfEmptyChildren')]
    public function testToExpressionWhenEveryChildIsEmptyThenIsEmpty(Group $group): void
    {
        /** @Given a group whose children carry no constraint, at one or two levels */

        /** @When writing it as the text of a filter */
        $expression = $group->toExpression();

        /** @Then there is no filter */
        self::assertSame('', $expression);
    }

    public function testToExpressionWhenOneChildIsEmptyThenLeavesItOut(): void
    {
        /** @Given a group joining an empty child and a comparison */
        $group = Group::of(filters: [
            Group::none(),
            Comparison::of(field: 'a', values: ['1'], operator: Operator::EQUAL)
        ], operator: LogicalOperator::AND);

        /** @When writing it as the text of a filter */
        $expression = $group->toExpression();

        /** @Then only the comparison is written */
        self::assertSame('a==1', $expression);
    }

    public function testToExpressionWhenReadFromARequestThenIsTheSameGroup(): void
    {
        /** @Given a group with an OR inside an AND */
        $group = Group::of(filters: [
            Group::of(filters: [
                Comparison::of(field: 'name', values: ['a;b'], operator: Operator::EQUAL),
                Comparison::of(field: 'name', values: ['c'], operator: Operator::EQUAL)
            ], operator: LogicalOperator::OR),
            Comparison::of(field: 'total', values: ['1', '2'], operator: Operator::IN)
        ], operator: LogicalOperator::AND);

        /** @And an endpoint that filters by both fields and allows OR */
        $schema = Schema::create()
            ->filterable(field: 'name', operators: Operator::cases())
            ->filterable(field: 'total', operators: Operator::cases())
            ->allowDisjunction();

        /** @When the endpoint reads the group written as the text of a filter */
        $criteria = Criteria::fromQuery(
            schema: $schema,
            request: Query::from(parameters: ['filter' => $group->toExpression()])
        );

        /** @Then it is the same group */
        self::assertEquals($group, $criteria->filter());
    }

    public static function groupsOfEmptyChildren(): array
    {
        $nested = Group::of(filters: [Group::none(), Group::none()], operator: LogicalOperator::OR);

        return [
            'One level'  => ['group' => $nested],
            'Two levels' => ['group' => Group::of(filters: [$nested], operator: LogicalOperator::AND)]
        ];
    }
}
