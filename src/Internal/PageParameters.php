<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\Http\Attribute;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\PageMemberNotAllowed;
use TinyBlocks\HttpQuery\Exceptions\PageNumberOutOfRange;
use TinyBlocks\HttpQuery\Exceptions\PageParameterIsInvalid;
use TinyBlocks\HttpQuery\Exceptions\PageSizeOutOfRange;

final readonly class PageParameters
{
    private function __construct(
        private RawParameter $size,
        private RawParameter $cursor,
        private RawParameter $number
    ) {
    }

    public static function from(Attribute $page, PagePosition $position): PageParameters
    {
        $parameters = $page->toArray();

        $isList = array_any($parameters, static fn(mixed $member, int|string $name): bool => is_int($name));

        if ($isList || $page->toString() !== '') {
            throw new PageParameterIsInvalid();
        }

        if (array_diff_key($parameters, ['size' => null, $position->value => null]) !== []) {
            throw PageMemberNotAllowed::from(position: $position->value);
        }

        return new PageParameters(
            size: RawParameter::from(attribute: Attribute::from(value: ($parameters['size'] ?? null))),
            cursor: RawParameter::from(attribute: Attribute::from(value: ($parameters['cursor'] ?? null))),
            number: RawParameter::from(attribute: Attribute::from(value: ($parameters['number'] ?? null)))
        );
    }

    public function size(): ?int
    {
        return match (true) {
            $this->size->isAbsent()  => null,
            $this->size->isInteger() => $this->size->toInteger(),
            default                  => throw PageSizeOutOfRange::malformed()
        };
    }

    public function cursor(): string
    {
        return $this->cursor->isNested() ? throw CursorIsInvalid::from(token: '') : $this->cursor->toString();
    }

    public function number(): int
    {
        return match (true) {
            $this->number->isAbsent()  => 1,
            $this->number->isInteger() => $this->number->toInteger(),
            default                    => throw PageNumberOutOfRange::malformed()
        };
    }
}
