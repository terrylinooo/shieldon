<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\Hostname;
use Shieldon\Core\Net\IpAddress;

/**
 * Denies visitors by the reverse DNS (PTR) hostname of their IP.
 *
 * - $deny lists domains; a hostname equal to or under one is denied.
 * - $requireHostname denies addresses without a PTR record.
 * - $requireForwardMatch denies hostnames whose A/AAAA records do not
 *   point back to the visitor's IP (forward-confirmed reverse DNS).
 *
 * The two flags together are 2.x strict mode. Every inspection costs a DNS
 * lookup, so give the rule a CachedResolver; with nothing configured it
 * does no lookup at all.
 */
final readonly class RdnsRule implements Stage
{
    /**
     * @var list<string>
     */
    private array $deny;

    /**
     * @param  iterable<string>  $deny
     *
     * @throws InvalidArgumentException when a domain is blank.
     */
    public function __construct(
        private HostnameResolver $resolver,
        iterable $deny = [],
        private bool $requireHostname = false,
        private bool $requireForwardMatch = false,
    ) {
        $this->deny = Fragments::from($deny, 'rDNS domain');
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        if ($this->deny === [] && ! $this->requireHostname && ! $this->requireForwardMatch) {
            return null;
        }

        $hostname = $this->resolver->hostname($visitor->ip);

        if ($hostname === null) {
            return $this->requireHostname || $this->requireForwardMatch
                ? Verdict::deny(Reason::RdnsDenied, 'no reverse DNS record')
                : null;
        }

        foreach ($this->deny as $domain) {
            if (Hostname::isWithin($hostname, $domain)) {
                return Verdict::deny(Reason::RdnsDenied, $hostname);
            }
        }

        if ($this->requireForwardMatch && ! self::pointsBack($this->resolver, $hostname, $visitor->ip)) {
            return Verdict::deny(Reason::RdnsDenied, $hostname.' does not resolve back');
        }

        return null;
    }

    /**
     * Whether $hostname resolves to $ip (the forward half of FCrDNS).
     *
     * @internal Shared with TrustedBotRule.
     */
    public static function pointsBack(HostnameResolver $resolver, string $hostname, string $ip): bool
    {
        foreach ($resolver->addresses($hostname) as $address) {
            if (IpAddress::equals($address, $ip)) {
                return true;
            }
        }

        return false;
    }
}
