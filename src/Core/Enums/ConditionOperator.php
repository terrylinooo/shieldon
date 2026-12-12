<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * How a condition of a component compares the part of the request it
 * reads with its value. None of them takes a regular expression, so no
 * condition can be slow to match whatever the request holds.
 */
enum ConditionOperator: string
{
    /** Exactly the value; case-insensitive for the method and the user agent. */
    case Equals = 'equals';

    /** Starts with the value. */
    case Prefix = 'prefix';

    /** The value with "*" standing for any run of characters, "/" included. */
    case Glob = 'glob';

    /** Holds the value, case-insensitive. */
    case Contains = 'contains';

    /** The header is sent and not blank; takes no value. */
    case Present = 'present';

    /** The address is the value, or inside the CIDR range it names. */
    case InRange = 'in_range';
}
