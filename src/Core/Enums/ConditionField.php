<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What part of the request a condition of a component reads.
 */
enum ConditionField: string
{
    /** The path, decoded, with a leading slash and without the query string. */
    case Path = 'path';

    /** The HTTP method, such as GET. */
    case Method = 'method';

    /** A header, by name. */
    case Header = 'header';

    case UserAgent = 'user_agent';

    /** The client IP, against an address or a CIDR range. */
    case Ip = 'ip';

    /**
     * The operators this field takes; the first is the one a form offers first.
     *
     * @return list<ConditionOperator>
     */
    public function operators(): array
    {
        return match ($this) {
            self::Path => [ConditionOperator::Prefix, ConditionOperator::Equals, ConditionOperator::Glob],
            self::Method => [ConditionOperator::Equals],
            self::Header => [ConditionOperator::Present, ConditionOperator::Equals, ConditionOperator::Contains],
            self::UserAgent => [ConditionOperator::Contains, ConditionOperator::Equals],
            self::Ip => [ConditionOperator::InRange],
        };
    }
}
