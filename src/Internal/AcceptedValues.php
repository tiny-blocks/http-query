<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

use TinyBlocks\HttpQuery\Exceptions\FilterValueNotAllowed;
use TinyBlocks\HttpQuery\ValueKind;

final readonly class AcceptedValues
{
    private function __construct(private ?ValueKind $kind, private ?array $listed)
    {
    }

    public static function from(?ValueKind $kind, ?array $listed): AcceptedValues
    {
        return new AcceptedValues(kind: $kind, listed: $listed);
    }

    public function permit(string $field, string $value): void
    {
        if (!is_null($this->listed) && !in_array($value, $this->listed, true)) {
            throw FilterValueNotAllowed::notPermitted(field: $field, value: $value);
        }

        if (!is_null($this->kind) && !$this->kind->matches(value: $value)) {
            throw FilterValueNotAllowed::kindMismatch(kind: $this->kind, field: $field, value: $value);
        }
    }
}
