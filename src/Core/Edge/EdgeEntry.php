<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Enums\IpFamily;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Net\IpRange;
use Shieldon\Core\Rules\Rule;

/**
 * One address or CIDR range on an edge firewall's blocklist.
 *
 * Entries are compared by $cidr, the canonical CIDR form, so "192.0.2.1",
 * "192.0.2.1/32" and "::ffff:192.0.2.1" are one entry. $reason and $since
 * come from the ban the entry was built from; an entry read back from a
 * provider has neither.
 */
final readonly class EdgeEntry
{
    /**
     * The canonical CIDR form: "192.0.2.1/32", "2001:db8::/48".
     */
    public string $cidr;

    public IpFamily $family;

    /**
     * When the ban began, to the second, or null when unknown.
     */
    public ?DateTimeImmutable $since;

    /**
     * @throws InvalidArgumentException when $range is not an IP address or CIDR range.
     */
    public function __construct(string $range, public ?Reason $reason = null, ?DateTimeImmutable $since = null)
    {
        $parsed = IpRange::parse($range);

        $this->cidr = $parsed->cidr();
        $this->family = $parsed->isIpv4() ? IpFamily::V4 : IpFamily::V6;
        $this->since = $since === null ? null : Timestamp::truncate($since);
    }

    /**
     * The entry for a stored ban: its address, reason and creation time
     * (for an escalated ban, when it became permanent).
     */
    public static function fromRule(Rule $rule): self
    {
        return new self($rule->ip, $rule->reason, $rule->createdAt);
    }

    public function range(): IpRange
    {
        return IpRange::parse($this->cidr);
    }

    public function isSingleAddress(): bool
    {
        return $this->range()->isSingleAddress();
    }

    /**
     * The address alone for a single address ("192.0.2.1"), the CIDR form
     * otherwise: what most providers take.
     */
    public function notation(): string
    {
        return $this->isSingleAddress() ? explode('/', $this->cidr, 2)[0] : $this->cidr;
    }
}
