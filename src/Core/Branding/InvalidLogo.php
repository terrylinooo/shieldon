<?php

declare(strict_types=1);

namespace Shieldon\Core\Branding;

use InvalidArgumentException;
use Shieldon\Core\Enums\LogoProblem;

/**
 * A file refused as a logo. $problem says why without parsing the message.
 */
final class InvalidLogo extends InvalidArgumentException
{
    public function __construct(public readonly LogoProblem $problem, string $message)
    {
        parent::__construct($message);
    }
}
