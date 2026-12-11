<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use InvalidArgumentException;

/**
 * A change to an account that the rules refuse: a username taken, a
 * password too short, the last Owner demoted or deleted. $field names the
 * input at fault, so the panel shows the message next to it.
 */
final class AccountException extends InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
