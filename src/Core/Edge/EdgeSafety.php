<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use InvalidArgumentException;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Net\IpRange;

/**
 * The addresses an edge firewall must never be told to block, whatever
 * the firewall decided about them.
 *
 * - Special-purpose ranges (RESERVED): private, loopback, link-local,
 *   documentation, multicast and the like. Pushed to the edge they would
 *   block nothing from the internet, or something of your own.
 * - $neverBlock: addresses and ranges you list, such as the server's own
 *   addresses, its load balancers or the office.
 * - $allowed: the allow list (IpRule's `allow`); a ban of an allowed
 *   address is a mistake the edge must not repeat for every visitor.
 * - $isTrustedBot: a verified crawler (TrustedBotRule::isVerified(...)).
 *
 * An entry is refused when it shares any address with one of them, so a
 * range a driver widened an address to never covers a protected address.
 */
final readonly class EdgeSafety
{
    /**
     * Not globally reachable, from the IANA special-purpose registries
     * (https://www.iana.org/assignments/iana-ipv4-special-registry/,
     * https://www.iana.org/assignments/iana-ipv6-special-registry/), plus
     * multicast and the IPv4 reserved block. 2001::/23 is refused whole,
     * though a few addresses in it are reachable: refusing too much only
     * leaves a ban to the firewall.
     */
    public const RESERVED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32',
        '3fff::/20', '5f00::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /** @var list<IpRange> */
    private array $reserved;

    /** @var list<IpRange> */
    private array $neverBlock;

    /** @var list<IpRange> */
    private array $allowed;

    /**
     * @param  iterable<mixed>  $neverBlock  Addresses and CIDR ranges.
     * @param  iterable<mixed>  $allowed  Addresses and CIDR ranges.
     * @param  (Closure(string): bool)|null  $isTrustedBot  Given a single address, whether it is a verified crawler.
     *
     * @throws InvalidEdgeSetting when an entry of $neverBlock or $allowed is not an address or range.
     */
    public function __construct(iterable $neverBlock = [], iterable $allowed = [], private ?Closure $isTrustedBot = null)
    {
        $this->reserved = array_map(IpRange::parse(...), self::RESERVED);
        $this->neverBlock = self::ranges($neverBlock, 'never_block');
        $this->allowed = self::ranges($allowed, 'allowed');
    }

    /**
     * Why $entry must not be pushed, or null when it may be.
     */
    public function exclusion(EdgeEntry $entry): ?EdgeExclusion
    {
        $range = $entry->range();

        return match (true) {
            self::overlaps($range, $this->reserved) => EdgeExclusion::Reserved,
            self::overlaps($range, $this->neverBlock) => EdgeExclusion::NeverBlock,
            self::overlaps($range, $this->allowed) => EdgeExclusion::Allowed,
            $this->isTrustedBot !== null && $range->isSingleAddress() && ($this->isTrustedBot)($entry->notation()) => EdgeExclusion::TrustedBot,
            default => null,
        };
    }

    /**
     * @param  list<IpRange>  $ranges
     */
    private static function overlaps(IpRange $range, array $ranges): bool
    {
        foreach ($ranges as $other) {
            if ($range->overlaps($other)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<mixed>  $entries
     * @return list<IpRange>
     */
    private static function ranges(iterable $entries, string $key): array
    {
        $ranges = [];

        foreach ($entries as $entry) {
            try {
                $ranges[] = IpRange::parse(is_string($entry) ? $entry : throw new InvalidArgumentException);
            } catch (InvalidArgumentException) {
                throw new InvalidEdgeSetting(sprintf('Every entry of %s must be an IP address or CIDR range, %s given.', $key, is_string($entry) ? '"'.$entry.'"' : get_debug_type($entry)), $key);
            }
        }

        return $ranges;
    }
}
