<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * The IP version of an address or range. Some edge firewalls keep the two
 * apart (AWS WAF has one IP set per version).
 */
enum IpFamily: string
{
    case V4 = 'ipv4';

    case V6 = 'ipv6';
}
