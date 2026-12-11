<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use InvalidArgumentException;

/**
 * A key the rules refuse to make: a scope its maker does not hold, an
 * expiry too far away or never for someone who is not an Owner, an
 * address list that does not parse. $field names the input at fault.
 */
final class ApiKeyException extends InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
