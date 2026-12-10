<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

/**
 * The kinds of value an editable setting holds.
 */
enum SettingType: string
{
    /** true or false; "true", "false", "1", "0", "on", "off" are read as such. */
    case Bool = 'bool';

    /** An integer; a string of digits is read as one. */
    case Int = 'int';

    /** An integer or null (null turns the option off). */
    case NullableInt = 'nullable_int';

    /** A string. */
    case String = 'string';

    /** A string or null; an empty string is read as null. */
    case NullableString = 'nullable_string';

    /** A list of strings. */
    case Strings = 'strings';

    /** A list of IPv4 or IPv6 addresses or CIDR ranges. */
    case IpRanges = 'ip_ranges';
}
