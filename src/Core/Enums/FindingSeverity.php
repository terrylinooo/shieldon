<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * How serious a finding of the order judge is.
 */
enum FindingSeverity: string
{
    /** The order breaks what a stage promises; it is refused. */
    case Error = 'error';

    /** The order works, but is questionable: dear, or not what it seems. */
    case Warning = 'warning';
}
