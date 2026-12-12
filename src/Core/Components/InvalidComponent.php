<?php

declare(strict_types=1);

namespace Shieldon\Core\Components;

use InvalidArgumentException;
use Throwable;

/**
 * A component definition that does not fit, with the field at fault
 * ("name", "conditions.2.value") when there is one, so a form can show
 * the message next to it.
 */
final class InvalidComponent extends InvalidArgumentException
{
    public function __construct(string $message, public readonly ?string $field = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The same message, its field put under $prefix ("conditions.2").
     */
    public function under(string $prefix): self
    {
        return new self($this->getMessage(), $this->field === null ? $prefix : $prefix.'.'.$this->field, $this);
    }
}
