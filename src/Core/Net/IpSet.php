<?php

declare(strict_types=1);

namespace Shieldon\Core\Net;

use InvalidArgumentException;

/**
 * A list of IP addresses and CIDR ranges, matched quickly.
 *
 * Single addresses go into a hash map (one lookup however long the list);
 * ranges are checked one by one.
 */
final readonly class IpSet
{
    /**
     * @param  array<string, string>  $addresses  Binary address => notation.
     * @param  list<IpRange>  $ranges
     */
    private function __construct(
        private array $addresses,
        private array $ranges,
    ) {}

    /**
     * @param  iterable<mixed>  $entries
     *
     * @throws InvalidArgumentException when an entry is not a valid address or range.
     */
    public static function from(iterable $entries): self
    {
        $addresses = [];
        $ranges = [];

        foreach ($entries as $entry) {
            if (! is_string($entry)) {
                throw new InvalidArgumentException(sprintf('IP lists must contain strings, %s given.', get_debug_type($entry)));
            }

            $range = IpRange::parse($entry);

            if ($range->isSingleAddress()) {
                $addresses[(string) IpAddress::pack(explode('/', trim($entry), 2)[0])] = $range->notation;
            } else {
                $ranges[] = $range;
            }
        }

        return new self($addresses, $ranges);
    }

    public function isEmpty(): bool
    {
        return $this->addresses === [] && $this->ranges === [];
    }

    /**
     * The entry that contains $ip, as it was written, or null.
     */
    public function match(string $ip): ?string
    {
        $packed = IpAddress::pack($ip);

        if ($packed === null) {
            return null;
        }

        if (isset($this->addresses[$packed])) {
            return $this->addresses[$packed];
        }

        foreach ($this->ranges as $range) {
            if ($range->containsPacked($packed)) {
                return $range->notation;
            }
        }

        return null;
    }

    public function contains(string $ip): bool
    {
        return $this->match($ip) !== null;
    }
}
