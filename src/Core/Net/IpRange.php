<?php

declare(strict_types=1);

namespace Shieldon\Core\Net;

use InvalidArgumentException;

/**
 * One IP address or CIDR range, IPv4 or IPv6.
 */
final readonly class IpRange
{
    private function __construct(
        public string $notation,
        private string $network,
        private string $mask,
        private int $prefix,
    ) {}

    /**
     * Parse "192.0.2.1", "192.0.2.0/24", "2001:db8::1" or "2001:db8::/32".
     *
     * Addresses are compared in IpAddress::pack() form, where IPv4-mapped
     * addresses are plain IPv4. A mapped range of /96 or longer
     * (::ffff:192.0.2.0/120) is therefore stored as IPv4, but a wider IPv6
     * range that merely covers the mapped block (::/0, ::ffff:0:0/80) never
     * matches a mapped address: list IPv4 ranges for IPv4 clients.
     *
     * @throws InvalidArgumentException when the notation is not valid.
     */
    public static function parse(string $notation): self
    {
        $notation = trim($notation);
        $parts = explode('/', $notation, 2);
        $packed = filter_var($parts[0], FILTER_VALIDATE_IP) === false ? false : inet_pton($parts[0]);

        if ($packed === false) {
            throw self::invalid($notation);
        }

        $bits = strlen($packed) * 8;
        $prefix = $bits;

        if (isset($parts[1])) {
            if (preg_match('/^(0|[1-9][0-9]{0,2})\z/', $parts[1]) !== 1 || (int) $parts[1] > $bits) {
                throw self::invalid($notation);
            }

            $prefix = (int) $parts[1];
        }

        // ::ffff:192.0.2.0/120 describes IPv4 addresses; store it as IPv4 so it
        // matches the canonical form IpAddress::pack() returns.
        if ($bits === 128 && $prefix >= 96 && str_starts_with($packed, IpAddress::V4_MAPPED_PREFIX)) {
            $packed = substr($packed, 12);
            $prefix -= 96;
        }

        $mask = self::mask(str_repeat("\xff", strlen($packed)), $prefix);

        return new self($notation, $packed & $mask, $mask, $prefix);
    }

    public function contains(string $ip): bool
    {
        $packed = IpAddress::pack($ip);

        return $packed !== null && $this->containsPacked($packed);
    }

    /**
     * @param  string  $packed  An address in IpAddress::pack() form.
     */
    public function containsPacked(string $packed): bool
    {
        return strlen($packed) === strlen($this->network)
            && ($packed & $this->mask) === $this->network;
    }

    public function isSingleAddress(): bool
    {
        return $this->prefix === strlen($this->network) * 8;
    }

    public function isIpv4(): bool
    {
        return strlen($this->network) === 4;
    }

    public function prefix(): int
    {
        return $this->prefix;
    }

    /**
     * The canonical CIDR form, the network address and its prefix
     * ("192.0.2.0/24", "2001:db8::/32", "192.0.2.1/32"), the same however
     * the range was written.
     */
    public function cidr(): string
    {
        return inet_ntop($this->network).'/'.$this->prefix;
    }

    /**
     * Whether the two ranges share at least one address: one of them holds
     * the other, since CIDR ranges never partly overlap. An IPv4 and an
     * IPv6 range never do.
     */
    public function overlaps(self $other): bool
    {
        if (strlen($this->network) !== strlen($other->network)) {
            return false;
        }

        $prefix = min($this->prefix, $other->prefix);

        return self::mask($this->network, $prefix) === self::mask($other->network, $prefix);
    }

    /**
     * The network part of a binary address: its first $prefix bits, the rest zeroed.
     */
    public static function mask(string $packed, int $prefix): string
    {
        $length = strlen($packed);
        $prefix = max(0, min($prefix, $length * 8));
        $full = intdiv($prefix, 8);
        $mask = str_repeat("\xff", $full);

        if ($full < $length) {
            $mask .= chr((0xFF << (8 - $prefix % 8)) & 0xFF);
            $mask .= str_repeat("\0", $length - $full - 1);
        }

        return $packed & $mask;
    }

    private static function invalid(string $notation): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('"%s" is not a valid IP address or CIDR range.', $notation));
    }
}
