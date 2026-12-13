<?php

declare(strict_types=1);

namespace Shieldon\Core\Rules;

use DateTimeImmutable;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Net\IpRange;

/**
 * Stores the bans deny verdicts ask for (Verdict::deny(ban: ...), a
 * BanRequest), as the honeypot (HoneypotRule) asks for one for a client
 * that requested a decoy URL, and the scanner probes (ProbeRule) for one
 * that keeps probing.
 *
 * The stage that asks stays free of side effects (the panel's dry run
 * may run it, and shows the ban it would ask for); the Firewall stores
 * the ban, as it stores TemporaryBans', and announces it (IpBanned). The
 * ban is a deny, not a temporary ban: a CAPTCHA cannot lift it, and
 * RuleListRule refuses the address on every later request.
 *
 * An internal address (loopback, private, shared or link-local: INTERNAL)
 * is denied but never banned. Such a client address almost always means
 * a proxy the app does not trust yet, whose one ban would shut out every
 * visitor behind it.
 *
 * A rule the address already has wins when it is an allow (an
 * administrator's, whatever the order of the stages), a manual ban
 * (whatever its length) or a ban that lasts at least as long; a
 * temporary ban or a shorter automatic ban is replaced. A verdict giving
 * Reason::ManualBan is never stored: that reason marks an
 * administrator's ban, which the edge firewalls get first.
 * That costs one lookup, and one write, only for a request that asked
 * for a ban; a verdict of a stored rule (RuleListRule::STORED_RULE)
 * costs nothing.
 *
 * A ban that waits for several requests (BanRequest::$after) is counted
 * in $counters, by reason and client (an IPv4 address, or the IPv6
 * network of $ipv6Prefix bits, as the filters count: a scanner rotating
 * through its /64 is one client), in windows of BanRequest::$within
 * seconds aligned to the epoch. The requests of the window and of the
 * one before are added up, so a client needs to stay under $after in any
 * two windows in a row to escape, not in each one: at most about
 * ($after - 1) / 2 requests a window, for good. Once the sum reaches
 * $after, each address of the client is asked to be banned once a window
 * (a counter claimed atomically), so requests arriving together store one
 * ban and announce it once, and each address a rotating scanner moves to
 * is banned at its first request. That is one counter write per request
 * that asks, two past the count. Without a counter store, the first
 * request bans. As with TemporaryBans, the lookup and the save are two
 * statements: two requests of a ban at once that does not wait both
 * save, the later one restarting the ban.
 */
final readonly class RequestedBans
{
    /**
     * The ranges whose addresses are never banned: where proxies, load
     * balancers and the host itself sit, not visitors from the internet.
     */
    public const INTERNAL = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.168.0.0/16',
        '::/128', '::1/128', 'fc00::/7', 'fe80::/10',
    ];

    /**
     * @var list<IpRange>
     */
    private array $internal;

    /**
     * @param  CounterStore|null  $counters  Counts the requests a ban waits for (BanRequest::$after); without it, the first bans.
     * @param  int  $ipv6Prefix  The IPv6 network those requests are counted by, as the filters' ipv6Prefix.
     */
    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
        private ?CounterStore $counters = null,
        private int $ipv6Prefix = 64,
    ) {
        $this->internal = array_map(IpRange::parse(...), self::INTERNAL);
    }

    /**
     * Store the ban the verdict asks for, and return it, or null when it
     * asks for none, the address is internal or it keeps the rule it has.
     */
    public function ban(Visitor $visitor, Verdict $verdict): ?Rule
    {
        $request = $verdict->ban;

        if ($request === null || $verdict->reason === null || ! $this->asks($visitor, $verdict)) {
            return null;
        }

        if (! $this->due($visitor, $verdict->reason, $request)) {
            return null;
        }

        $now = $this->clock->now();
        $seconds = $request->seconds;
        $expiresAt = $seconds === null ? null : $now->setTimestamp($now->getTimestamp() + $seconds);
        $existing = $this->rules->find($visitor->ip);

        if ($existing !== null && self::keeps($existing, $expiresAt)) {
            return null;
        }

        $ban = Rule::deny($visitor->ip, $verdict->reason, $now, $expiresAt);
        $this->rules->save($ban);

        return $ban;
    }

    /**
     * Whether the verdict asks for a ban this class would store, the
     * address's current rule aside: a deny with a BanRequest, not a stored
     * rule's own verdict, not the reason of a manual ban (which only an
     * administrator gives, and which the edge firewalls get first), and
     * not for an internal address. The panel's dry run asks it too.
     */
    public function asks(Visitor $visitor, Verdict $verdict): bool
    {
        return $verdict->ban !== null
            && $verdict->action === Action::Deny
            && $verdict->reason !== null
            && $verdict->reason !== Reason::ManualBan
            && ! isset($verdict->context[RuleListRule::STORED_RULE])
            && ! $this->isInternal($visitor->ip);
    }

    /**
     * Whether this request is the one the ban waits for: always for a ban
     * that waits for none; else the first of its address once the client
     * made $after requests within this window and the one before (see the
     * class).
     */
    private function due(Visitor $visitor, Reason $reason, BanRequest $request): bool
    {
        if ($request->after < 2 || $request->within === null || $this->counters === null) {
            return true;
        }

        $window = intdiv($this->clock->now()->getTimestamp(), $request->within);
        $client = IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);
        $key = static fn (int $window, string $who): string => sprintf('shieldon:ban_after:%s:%d:%d:%s', $reason->value, $request->within, $window, $who);
        // Kept for two windows: the next one adds it up too.
        $count = $this->counters->increment($key($window, $client), 2 * $request->within)
            + $this->counters->get($key($window - 1, $client));

        return $count >= $request->after
            && $this->counters->increment($key($window, 'asked:'.$visitor->ip), $request->within) === 1;
    }

    /**
     * Whether $ip is in an INTERNAL range.
     */
    public function isInternal(string $ip): bool
    {
        foreach ($this->internal as $range) {
            if ($range->contains($ip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The verdict for a visitor just banned: `retry_after` is how long
     * the ban lasts, and is left out for a ban for good.
     */
    public function announce(Verdict $verdict, Rule $ban): Verdict
    {
        $seconds = $ban->secondsLeft($this->clock->now());

        return $seconds === null ? $verdict : $verdict->withContext(['retry_after' => $seconds]);
    }

    /**
     * Whether $existing stays instead of a ban until $expiresAt (null: for good).
     */
    private static function keeps(Rule $existing, ?DateTimeImmutable $expiresAt): bool
    {
        return match ($existing->type) {
            RuleType::Allow => true,
            RuleType::TemporaryDeny => false,
            // A manual ban stays whatever its length: it keeps its reason, and its place at the edge.
            RuleType::Deny => $existing->reason === Reason::ManualBan
                || $existing->expiresAt === null
                || ($expiresAt !== null && $existing->expiresAt >= $expiresAt),
        };
    }
}
