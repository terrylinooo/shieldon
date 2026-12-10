<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use InvalidArgumentException;
use Throwable;

/**
 * A setting value, or a change of settings, that is refused.
 *
 * $key names the setting at fault when there is one, so a form can show
 * the message next to its field without reading the message.
 */
final class InvalidSetting extends InvalidArgumentException
{
    public function __construct(string $message, public readonly ?string $key = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
