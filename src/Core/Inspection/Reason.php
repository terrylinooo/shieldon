<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * Why the firewall reached a verdict.
 */
enum Reason: string
{
    case Allowlisted = 'allowlisted';
    case Denylisted = 'denylisted';
    case Manual = 'manual';
    case TooManyRequests = 'too_many_requests';
    case SuspiciousBehavior = 'suspicious_behavior';
    case OnlineLimitReached = 'online_limit_reached';
}
