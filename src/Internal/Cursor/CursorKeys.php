<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal\Cursor;

use TinyBlocks\HttpQuery\Cursor\Token;
use TinyBlocks\HttpQuery\Exceptions\CursorIsInvalid;
use TinyBlocks\HttpQuery\Sort;
use TinyBlocks\HttpQuery\ValueKind;

final readonly class CursorKeys
{
    private function __construct(private array $kinds)
    {
    }

    public static function createFromEmpty(): CursorKeys
    {
        return new CursorKeys(kinds: []);
    }

    public function with(ValueKind $kind, string $field): CursorKeys
    {
        return new CursorKeys(kinds: array_replace($this->kinds, [$field => $kind]));
    }

    public function permit(Sort $sort, Token $cursor): Token
    {
        $fields = $sort->fields();
        $bound = $cursor->boundTo(sort: $sort);
        $keys = $bound->keyedBy(fields: $fields);

        foreach ($fields as $field) {
            $kind = ($this->kinds[$field] ?? null);

            if ($kind instanceof ValueKind && !CursorValue::from(value: $keys[$field])->fits(kind: $kind)) {
                throw CursorIsInvalid::kindMismatch(kind: $kind, field: $field, token: $cursor->toString());
            }
        }

        return $bound;
    }
}
