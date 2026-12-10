<?php

declare(strict_types=1);

namespace Shieldon\Core\Net;

use InvalidArgumentException;

/**
 * Helpers for comparing IP addresses in their binary form.
 */
final class IpAddress
{
    public const V4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /**
     * The canonical binary form of an IP address, or null when it is not one.
     *
     * IPv4-mapped IPv6 addresses (::ffff:192.0.2.1) collapse to their IPv4
     * form, so a dual-stack server and an IPv4 list agree.
     */
    public static function pack(string $ip): ?string
    {
        // filter_var() decides what an address is, the same on every C
        // library; inet_pton() only converts what it accepted.
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 16 && str_starts_with($packed, self::V4_MAPPED_PREFIX)) {
            return substr($packed, 12);
        }

        return $packed;
    }

    /**
     * The canonical text form of an IP address, or null when it is not one:
     * lower case, IPv6 compressed, IPv4-mapped addresses as plain IPv4.
     */
    public static function canonical(string $ip): ?string
    {
        $packed = self::pack($ip);

        return $packed === null ? null : (string) inet_ntop($packed);
    }

    public static function equals(string $a, string $b): bool
    {
        $packed = self::pack($a);

        return $packed !== null && $packed === self::pack($b);
    }

    /**
     * @throws InvalidArgumentException when the prefix is not between 1 and 128.
     */
    public static function assertIpv6Prefix(int $prefix): void
    {
        if ($prefix < 1 || $prefix > 128) {
            throw new InvalidArgumentException(sprintf('An IPv6 prefix must be between 1 and 128, %d given.', $prefix));
        }
    }

    /**
     * A stable key for per-client counters.
     *
     * IPv4 addresses are kept whole. IPv6 addresses are cut to their first
     * $ipv6Prefix bits, because one subscriber usually owns a whole /64 and
     * could otherwise rotate addresses to dodge every limit.
     */
    public static function clientKey(string $ip, int $ipv6Prefix = 64): string
    {
        $packed = self::pack($ip);

        if ($packed === null) {
            return $ip;
        }

        if (strlen($packed) === 4) {
            return (string) inet_ntop($packed);
        }

        $network = IpRange::mask($packed, $ipv6Prefix);

        return inet_ntop($network).($ipv6Prefix < 128 ? '/'.$ipv6Prefix : '');
    }
}
