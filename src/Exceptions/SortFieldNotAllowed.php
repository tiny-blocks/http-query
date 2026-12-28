<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Code;

/**
 * Raised when an incoming sort orders by a field not declared sortable on the schema.
 *
 * The consumer declares the sortable fields on the schema. When the schema declares none, any
 * client-provided sort is rejected, and an order by an undeclared field is likewise rejected.
 */
final class SortFieldNotAllowed extends InvalidArgumentException implements HttpQueryException
{
    private const string REASON_TEMPLATE = 'Sort field <%s> is not allowed.';

    private function __construct(private readonly string $field)
    {
        $template = SortFieldNotAllowed::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $field), code: Code::BAD_REQUEST->value);
    }

    /**
     * Creates a SortFieldNotAllowed from the disallowed field.
     *
     * @param string $field The field the schema did not declare sortable.
     * @return SortFieldNotAllowed The composed exception describing the disallowed field.
     */
    public static function from(string $field): SortFieldNotAllowed
    {
        return new SortFieldNotAllowed(field: $field);
    }

    /**
     * Returns the disallowed field.
     *
     * @return string The disallowed field, without the minus of a descending order.
     */
    public function field(): string
    {
        return $this->field;
    }
}
