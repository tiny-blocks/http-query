<?php

declare(strict_types=1);

namespace Test\TinyBlocks\HttpQuery\Unit\Cursor;

use DateTimeImmutable;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Test\TinyBlocks\HttpQuery\Models\Identifier;
use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Direction;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\Internal\Cursor\CursorCodec;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\Time\Instant;

final class TokenTest extends TestCase
{
    public function testFromKeysWhenKeysGivenThenIsPresent(): void
    {
        /** @Given a token backed by ordering key values */
        $token = Token::fromKeys(keys: ['x']);

        /** @When inspecting whether the token is absent */
        $isAbsent = $token->isAbsent();

        /** @Then it reports itself as present */
        self::assertFalse($isAbsent);
    }

    public function testFromWhenEmptyTokenGivenThenIsAbsent(): void
    {
        /** @Given a token backed by an empty incoming string */
        $token = Token::from(token: '');

        /** @When inspecting whether the token is absent */
        $isAbsent = $token->isAbsent();

        /** @Then it reports itself as absent */
        self::assertTrue($isAbsent);
    }

    public function testBoundToWhenTokenIsAbsentThenStaysAbsent(): void
    {
        /** @Given an absent token */
        $token = Token::none();

        /** @When binding it to a sort */
        $bound = $token->boundTo(sort: Sort::fromExpression(expression: 'id'));

        /** @Then it stays absent */
        self::assertTrue($bound->isAbsent());
        self::assertSame('', $bound->toString());
    }

    public function testFromWhenNonEmptyTokenGivenThenIsPresent(): void
    {
        /** @Given a token backed by a non-empty incoming string */
        $token = Token::from(token: 'abc');

        /** @When inspecting whether the token is absent */
        $isAbsent = $token->isAbsent();

        /** @Then it reports itself as present */
        self::assertFalse($isAbsent);
    }

    public function testNoneThenAbsentWithEmptyKeysAndEmptyToken(): void
    {
        /** @Given an absent token */
        $token = Token::none();

        /** @When inspecting the absent token */
        $isAbsent = $token->isAbsent();

        /** @Then it reports itself as absent */
        self::assertTrue($isAbsent);

        /** @And it decodes to no key values */
        self::assertSame([], $token->toArray());

        /** @And it renders an empty string */
        self::assertSame('', $token->toString());
    }

    public function testKeyedByWhenTokenAbsentThenEveryFieldIsNull(): void
    {
        /** @Given an absent token */
        $token = Token::none();

        /** @When keying the decoded values by the sort field names */
        $keyed = $token->keyedBy(fields: ['created_at', 'id']);

        /** @Then every field is present with a null value */
        self::assertSame(['created_at' => null, 'id' => null], $keyed);
    }

    public function testToArrayWhenKeyIsAnInstantThenKeepsTheInstant(): void
    {
        /** @Given a moment with microseconds */
        $moment = Instant::fromString(value: '2026-02-17T10:30:00.654321+00:00');

        /** @When reading the keys of a token created from it */
        $keys = Token::fromKeys(keys: [$moment, 2])->toArray();

        /** @Then the moment is the same one */
        self::assertSame([$moment, 2], $keys);
    }

    public function testFromKeysWhenKeysGivenThenDecodesToTheSameKeys(): void
    {
        /** @Given a token backed by ordering key values */
        $token = Token::fromKeys(keys: ['2024-01-01', 42]);

        /** @When decoding the token into key values */
        $keys = $token->toArray();

        /** @Then it yields the original key values */
        self::assertSame(['2024-01-01', 42], $keys);
    }

    public function testBoundToWhenKeysGivenThenTheTokenCarriesTheSort(): void
    {
        /** @Given a token built from key values */
        $token = Token::fromKeys(keys: ['2026-01-15', 7]);

        /** @When binding it to a sort */
        $bound = $token->boundTo(sort: Sort::fromExpression(expression: '-created_at,id'));

        /** @Then its string differs from the unbound one */
        self::assertNotSame($token->toString(), $bound->toString());

        /** @And it still decodes to the same key values */
        self::assertSame(['2026-01-15', 7], Token::from(token: $bound->toString())->toArray());
    }

    public function testKeyedByWhenKeysPresentThenValuesAreKeyedByField(): void
    {
        /** @Given a token backed by ordering key values */
        $token = Token::fromKeys(keys: ['2024-01-01', 42]);

        /** @When keying the decoded values by the sort field names */
        $keyed = $token->keyedBy(fields: ['created_at', 'id']);

        /** @Then the values are keyed by the field names in order */
        self::assertSame(['created_at' => '2024-01-01', 'id' => 42], $keyed);
    }

    public function testFromKeysWhenEncodedThenTokenIsUrlSafeAndUnpadded(): void
    {
        /** @Given a token backed by key values whose base64 payload carries plus, slash, and padding */
        $token = Token::fromKeys(keys: ['>>>???']);

        /** @When rendering the opaque token */
        $rendered = $token->toString();

        /** @Then it renders the base64url form, translating plus and slash and dropping the padding */
        self::assertSame('WyI-Pj4_Pz8iXQ', $rendered);
    }

    #[DataProvider('keysWithoutASingleValue')]
    public function testToStringWhenAKeyIsNotASingleValueThenItIsRefused(mixed $key, string $type): void
    {
        /** @Given a token whose second key is written as a list or an object */
        $token = Token::fromKeys(keys: [1, $key]);

        /** @Then its type is named, as a mistake of the endpoint */
        $this->expectException(CursorIsNotEncodable::class);
        $this->expectExceptionCode(0);
        $this->expectExceptionMessage(
            sprintf('Cursor key value of type <%s> is not written as a single value.', $type)
        );

        /** @When writing the token */
        $token->toString();
    }

    public function testBoundToWhenReceivedWithoutASortThenAcceptsAnySort(): void
    {
        /** @Given the string of a token that carries no sort, as every release up to 3.4.0 issued them */
        $received = 'WyIyMDI2LTAxLTE1VDEwOjMwOjAwWiIsMl0';

        /** @When a token wrapping that string is bound to a sort */
        $bound = Token::from(token: $received)->boundTo(sort: Sort::fromExpression(expression: '-created_at,id'));

        /** @Then the string is kept as it came */
        self::assertSame($received, $bound->toString());

        /** @And its key values are kept */
        self::assertSame(['2026-01-15T10:30:00Z', 2], $bound->toArray());
    }

    public function testBoundToWhenReceivedForTheSameSortThenKeepsTheString(): void
    {
        /** @Given the string of a token bound to a sort */
        $received = Token::fromKeys(keys: [7])->boundTo(sort: Sort::fromExpression(expression: '-id'))->toString();

        /** @When a token wrapping that string is bound to the same sort */
        $bound = Token::from(token: $received)->boundTo(sort: Sort::fromExpression(expression: '-id'));

        /** @Then the string is kept as it came */
        self::assertSame($received, $bound->toString());

        /** @And the key values are kept */
        self::assertSame(['id' => 7], $bound->keyedBy(fields: ['id']));
    }

    public function testKeyedByWhenCountMismatchesThenThrowsCursorIsInvalid(): void
    {
        /** @Given a token backed by a single key value */
        $token = Token::fromKeys(keys: [5]);

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);

        /** @When keying the decoded values by two field names */
        $token->keyedBy(fields: ['created_at', 'id']);
    }

    public function testKeyedByWhenCountMismatchesAndAKeyIsNotEncodableThenThrowsCursorIsInvalid(): void
    {
        /** @Given a token backed by a single key value, which has no form in JSON */
        $token = Token::fromKeys(keys: [NAN]);

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);

        /** @When keying the values by two field names */
        $token->keyedBy(fields: ['created_at', 'id']);
    }

    #[DataProvider('forgedPayloads')]
    public function testToArrayWhenPayloadIsForgedThenThrowsCursorIsInvalid(string $payload): void
    {
        /** @Given a payload no release ever encodes */

        /** @Then an exception indicating the cursor is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Cursor token is invalid and could not be decoded.');

        /** @When reading the key values of a token carrying it */
        Token::from(token: base64_encode($payload))->toArray();
    }

    public function testFromKeysWhenKeysAreGappedThenDecodesToAReindexedList(): void
    {
        /** @Given a token backed by ordering key values held under gapped integer keys */
        $token = Token::fromKeys(keys: [5 => 'x', 9 => 'y']);

        /** @When decoding the token into key values */
        $keys = $token->toArray();

        /** @Then it yields the values as a zero-based list */
        self::assertSame(['x', 'y'], $keys);
    }

    #[DataProvider('moments')]
    public function testToStringWhenKeyIsAnInstantThenCarriesItsMicroseconds(string $moment, string $key): void
    {
        /** @Given a token created from a moment */
        $token = Token::fromKeys(keys: [Instant::fromString(value: $moment), 2]);

        /** @When reading the text of the token */
        $text = $token->toString();

        /** @Then it carries the whole moment, with a fraction only when there is one */
        self::assertSame([$key, 2], Token::from(token: $text)->toArray());
    }

    #[DataProvider('keysWrittenAsASingleValue')]
    public function testToStringWhenAnObjectIsWrittenAsASingleValueThenItIsRead(mixed $key, mixed $expected): void
    {
        /** @Given a token whose key is an object that JSON writes as a single value */
        $token = Token::fromKeys(keys: [$key]);

        /** @When reading the token that was written */
        $keys = Token::from(token: $token->toString())->toArray();

        /** @Then the key is that value */
        self::assertSame([$expected], $keys);
    }

    #[DataProvider('otherSorts')]
    public function testBoundToWhenIssuedForAnotherSortThenThrowsCursorIsInvalid(string $expression): void
    {
        /** @Given a sort expression other than the one the token was issued for */

        /** @And a token wrapping the string of one issued for a descending creation time */
        $token = Token::from(
            token: Token::fromKeys(keys: ['2026-01-15', 7])
                ->boundTo(sort: Sort::fromExpression(expression: '-created_at,id'))
                ->toString()
        );

        /** @Then an exception indicating the token belongs to another sort is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Cursor token was issued for another sort.');

        /** @When binding it to the other sort */
        $token->boundTo(sort: Sort::fromExpression(expression: $expression));
    }

    public function testToArrayWhenTokenDecodesToObjectThenThrowsCursorIsInvalid(): void
    {
        /** @Given a base64url token whose decoded payload is a JSON object rather than a list */
        $token = Token::from(token: rtrim(strtr(base64_encode('{"a":1}'), '+/', '-_'), '='));

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('could not be decoded');

        /** @When decoding the token into key values */
        $token->toArray();
    }

    public function testToArrayWhenTokenDecodesToScalarThenThrowsCursorIsInvalid(): void
    {
        /** @Given a base64url token whose decoded payload is the JSON scalar 5 */
        $token = Token::from(token: rtrim(strtr(base64_encode('5'), '+/', '-_'), '='));

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('could not be decoded');

        /** @When decoding the token into key values */
        $token->toArray();
    }

    #[DataProvider('tokensInTheStandardAlphabet')]
    public function testToArrayWhenTokenUsesTheStandardAlphabetThenDecodesTheKeys(string $token, array $keys): void
    {
        /** @Given a token written with the standard Base64 alphabet and padding */

        /** @When reading its key values */
        $actual = Token::from(token: $token)->toArray();

        /** @Then the key values are decoded */
        self::assertSame($keys, $actual);
    }

    public function testToStringWhenKeyHasANullByteThenThrowsCursorIsNotEncodable(): void
    {
        /** @Given a token backed by a text with a null byte */
        $token = Token::fromKeys(keys: ["a\0b"]);

        /** @Then an exception telling that the cursor could not be read back is raised */
        $this->expectException(CursorIsNotEncodable::class);
        $this->expectExceptionMessage(
            'Cursor key value has a null byte, which the cursor refuses when it is read back.'
        );

        /** @When reading the text of the token */
        $token->toString();
    }

    #[DataProvider('tokensOutsideTheAlphabet')]
    public function testToArrayWhenTokenLeavesTheAlphabetThenThrowsCursorIsInvalid(string $token): void
    {
        /** @Given a token carrying a character outside the alphabet or misplaced padding */

        /** @Then an exception indicating the cursor is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionCode(400);

        /** @When reading its key values */
        Token::from(token: $token)->toArray();
    }

    public function testFromKeysWhenRoundTrippedThroughTokenThenYieldsTheOriginalKeys(): void
    {
        /** @Given the opaque token produced from ordering key values */
        $token = Token::fromKeys(keys: ['2024-01-01', 42])->toString();

        /** @And the token is not empty */
        self::assertNotSame('', $token);

        /** @When rebuilding a token from that string and decoding it */
        $keys = Token::from(token: $token)->toArray();

        /** @Then it yields the original key values */
        self::assertSame(['2024-01-01', 42], $keys);
    }

    #[DataProvider('unencodableKeys')]
    public function testToStringWhenJsonCannotCarryAKeyThenThrowsCursorIsNotEncodable(
        float|string $key,
        string $reason
    ): void {
        /** @Given a key value that JSON cannot carry and the reason of its encoder */

        /** @And a token backed by a valid key and that one */
        $token = Token::fromKeys(keys: [1, $key]);

        try {
            /** @When reading the text of the token */
            $token->toString();

            self::fail('CursorIsNotEncodable was expected.');
        } catch (CursorIsNotEncodable $failure) {
            /** @Then the message tells the reason and never the value */
            $template = 'Cursor key values cannot be encoded as JSON: %s.';

            self::assertSame(sprintf($template, $reason), $failure->getMessage());

            /** @And the failure of the encoder is kept */
            self::assertInstanceOf(JsonException::class, $failure->getPrevious());
        }
    }

    public function testToArrayWhenTokenCarriesInvalidCharacterThenThrowsCursorIsInvalid(): void
    {
        /** @Given a token carrying a character outside the base64url alphabet */
        $token = Token::from(token: 'WzEsMl0!');

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('could not be decoded');

        /** @When decoding the token into key values */
        $token->toArray();
    }

    public function testFromKeysWhenRoundTrippedThroughUrlSafeTokenThenYieldsTheOriginalKeys(): void
    {
        /** @Given the opaque token produced from key values whose base64 payload carries plus and slash */
        $token = Token::fromKeys(keys: ['>>>???'])->toString();

        /** @When rebuilding a token from that URL-safe string and decoding it */
        $keys = Token::from(token: $token)->toArray();

        /** @Then it yields the original key values */
        self::assertSame(['>>>???'], $keys);
    }

    public function testConstructorWhenInvokedThroughReflectionThenInstantiatesTheStaticOnlyCodec(): void
    {
        /** @Given an uninitialized instance of the static-only cursor codec */
        $codec = new ReflectionClass(CursorCodec::class)->newInstanceWithoutConstructor();

        /** @When invoking its otherwise-uncallable private constructor */
        new ReflectionMethod(CursorCodec::class, '__construct')->invoke($codec);

        /** @Then the static-only cursor codec is instantiated */
        self::assertInstanceOf(CursorCodec::class, $codec);
    }

    public function testToArrayWhenTokenDecodesToListWithNestedStructureThenThrowsCursorIsInvalid(): void
    {
        /** @Given a base64url token whose decoded list carries a nested array and object */
        $token = Token::from(token: rtrim(strtr(base64_encode('[["x"],{"a":1}]'), '+/', '-_'), '='));

        /** @Then an exception indicating the cursor token is invalid is raised */
        $this->expectException(CursorIsInvalid::class);
        $this->expectExceptionMessage('could not be decoded');

        /** @When decoding the token into key values */
        $token->toArray();
    }

    public static function moments(): array
    {
        return [
            'Whole second'  => ['moment' => '2026-02-17T10:30:00+00:00', 'key' => '2026-02-17T10:30:00+00:00'],
            'Another zone'  => [
                'moment' => '2026-02-17T07:30:00.000001-03:00',
                'key'    => '2026-02-17T10:30:00.000001+00:00'
            ],
            'Tenth of one'  => ['moment' => '2026-02-17T10:30:00.1+00:00', 'key' => '2026-02-17T10:30:00.100000+00:00'],
            'Microseconds'  => [
                'moment' => '2026-02-17T10:30:00.654321+00:00',
                'key'    => '2026-02-17T10:30:00.654321+00:00'
            ]
        ];
    }

    public static function otherSorts(): array
    {
        return [
            'Other field'        => ['expression' => '-updated_at,id'],
            'Swapped fields'     => ['expression' => 'id,-created_at'],
            'Reversed direction' => ['expression' => 'created_at,id']
        ];
    }

    public static function forgedPayloads(): array
    {
        return [
            'Null'                     => ['payload' => 'null'],
            'Not JSON'                 => ['payload' => 'nope'],
            'Map of keys'              => ['payload' => '{"1":7}'],
            'NUL in a key'             => ['payload' => '[7,"a\u0000b"]'],
            'Nested key'               => ['payload' => '["e9ca40df",[[1]]]'],
            'Map of bound keys'        => ['payload' => '["e9ca40df",{"1":7}]'],
            'Signature is a number'    => ['payload' => '[5,[7]]'],
            'Signature is not present' => ['payload' => '[null,[7]]']
        ];
    }

    public static function unencodableKeys(): array
    {
        return [
            'Infinity'     => ['key' => INF, 'reason' => 'Inf and NaN cannot be JSON encoded'],
            'Not a number' => ['key' => NAN, 'reason' => 'Inf and NaN cannot be JSON encoded'],
            'Binary text'  => [
                'key'    => "\xff\xfe",
                'reason' => 'Malformed UTF-8 characters, possibly incorrectly encoded'
            ]
        ];
    }

    public static function keysWithoutASingleValue(): array
    {
        return [
            'List'            => ['key' => [1, 2], 'type' => 'array'],
            'Map'             => ['key' => ['id' => 1], 'type' => 'array'],
            'Date-time'       => ['key' => new DateTimeImmutable('2026-01-15'), 'type' => 'DateTimeImmutable'],
            'Object of a row' => ['key' => (object)['id' => 1], 'type' => 'stdClass']
        ];
    }

    public static function tokensOutsideTheAlphabet(): array
    {
        return [
            'Inner space'         => ['token' => 'WzEw XQ'],
            'Leading space'       => ['token' => ' WzEwXQ'],
            'Trailing space'      => ['token' => 'WzEwXQ '],
            'Trailing newline'    => ['token' => "WzEwXQ\n"],
            'Carriage return'     => ['token' => "WzEw\r\nXQ"],
            'Padding in front'    => ['token' => '=WzEwXQ'],
            'Padding in excess'   => ['token' => 'WzEwXQ==='],
            'Nothing but padding' => ['token' => '==']
        ];
    }

    public static function keysWrittenAsASingleValue(): array
    {
        return [
            'Backed enum' => ['key' => Direction::DESCENDING, 'expected' => Direction::DESCENDING->value],
            'Own JSON'    => ['key' => new Identifier(value: 'order-1'), 'expected' => 'order-1']
        ];
    }

    public static function tokensInTheStandardAlphabet(): array
    {
        return [
            'Plus'    => ['token' => 'WyI+Pj4iXQ==', 'keys' => ['>>>']],
            'Slash'   => ['token' => 'WyI/Pz8iXQ==', 'keys' => ['???']],
            'Padding' => ['token' => 'WzEwXQ==', 'keys' => [10]]
        ];
    }
}
