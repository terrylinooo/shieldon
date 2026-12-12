<?php

declare(strict_types=1);

namespace Shieldon\Core\Rules;

use DateTimeImmutable;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpRange;

/**
 * Stores the bans deny verdicts ask for (Verdict::deny(ban: ...), a
 * BanRequest), as the honeypot (HoneypotRule) asks for one for a client
 * that requested a decoy URL.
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
 * costs nothing. As with TemporaryBans, the lookup and the save are two
 * statements: two such requests at the same moment both save, the later
 * one restarting the ban.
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

    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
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
