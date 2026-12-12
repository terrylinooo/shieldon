<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Dns\ForwardConfirmation;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\Hostname;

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
 *
 * The cache is keyed by address, so a client that rotates through many
 * addresses (an IPv6 /64 with a slow reverse zone it controls) misses it on
 * every request and holds a worker for the system resolver's timeout each
 * time. Unlike TrustedBotRule, this rule has no lookup budget: keep it off
 * on sites reachable over IPv6 unless something in front of it (a CDN, a
 * proxy rule) bounds how many new addresses one network can bring.
 */
final readonly class RdnsRule implements DescribedStage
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

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'rdns',
            name: 'Reverse DNS',
            description: 'Denies visitors by the reverse DNS hostname of their address: a listed domain or one under it (without regard to letter case), and, when those options are on, no hostname or one that does not resolve back. A DNS lookup for each new address (then cached) with no budget, so a client rotating IPv6 addresses can hold workers in slow lookups: turn it on only behind a CDN or a proxy rate limit.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Dns,
            settings: ['rules.rdns.'],
        );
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

        if ($this->requireForwardMatch && ! ForwardConfirmation::pointsBack($this->resolver, $hostname, $visitor->ip)) {
            return Verdict::deny(Reason::RdnsDenied, $hostname.' does not resolve back');
        }

        return null;
    }
}
