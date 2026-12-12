<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Dns\ForwardConfirmation;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\Filters\Window;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * Lets verified search engine and social network crawlers through.
 *
 * A visitor whose User-Agent claims to be a trusted bot is verified with
 * forward-confirmed reverse DNS: the IP's PTR hostname must be under one of
 * the bot's domains, and that hostname must resolve back to the IP.
 *
 * - Verified: allowed, skipping every later stage (detail: the bot name).
 * - Claimed but not verified: denied as an impostor, unless $denyImpostors
 *   is off, in which case the visitor continues down the pipeline.
 * - Not claiming a bot: no DNS lookup, next stage.
 *
 * DNS lookups block for as long as the system resolver waits, and anyone
 * can send a Googlebot User-Agent from an address whose reverse zone they
 * control and leave unanswered. So lookups are rationed:
 *
 * - Each outcome is remembered per address in the CounterStore, verified
 *   ones for $rememberVerified seconds and impostors for $rememberImpostors
 *   (shorter, so a transient DNS failure does not lock a real crawler out
 *   for long). A remembered address costs no lookup and no budget.
 * - Fresh verifications are limited per client (an IPv4 address or an IPv6
 *   network of $ipv6Prefix bits) to $lookupsPerClient a minute, and across
 *   all clients to $lookupsTotal a minute (null for no global limit).
 * - A claim over budget is not verified and not denied: the visitor
 *   continues down the pipeline like any other, so the later filters still
 *   apply and a real crawler arriving in a burst is not shut out.
 *
 * The budgets only hold if the CounterStore is shared by every request that
 * can reach this rule. With a store that lives in one PHP-FPM request (such
 * as InMemoryCounterStore there) every request starts a fresh budget and a
 * client rotating addresses gets a lookup per request.
 */
final readonly class TrustedBotRule implements DescribedStage
{
    /**
     * @var list<TrustedBot>
     */
    private array $bots;

    private Window $minute;

    /**
     * @param  iterable<mixed>|null  $bots  TrustedBot instances; null for TrustedBot::defaults().
     *
     * @throws InvalidArgumentException when a list entry is not a TrustedBot or a number is out of range.
     */
    public function __construct(
        private HostnameResolver $resolver,
        private CounterStore $counters,
        Clock $clock,
        ?iterable $bots = null,
        private bool $denyImpostors = true,
        private int $lookupsPerClient = 10,
        private ?int $lookupsTotal = 100,
        private int $ipv6Prefix = 64,
        private int $rememberVerified = 3600,
        private int $rememberImpostors = 300,
    ) {
        IpAddress::assertIpv6Prefix($ipv6Prefix);

        if ($lookupsPerClient < 1 || ($lookupsTotal !== null && $lookupsTotal < 1)) {
            throw new InvalidArgumentException('Trusted bot lookup limits must be at least 1.');
        }

        if ($rememberVerified < 1 || $rememberImpostors < 1) {
            throw new InvalidArgumentException('Trusted bot verifications must be remembered for at least one second.');
        }

        $list = [];

        foreach ($bots ?? TrustedBot::defaults() as $bot) {
            if (! $bot instanceof TrustedBot) {
                throw new InvalidArgumentException(sprintf('Trusted bots must be %s instances.', TrustedBot::class));
            }

            $list[] = $bot;
        }

        $this->bots = $list;
        $this->minute = new Window($counters, $clock, 60);
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'trusted_bots',
            name: 'Trusted crawlers',
            description: 'Lets search engine and social network crawlers through once reverse and forward DNS confirm them, and they skip every later stage; a client that only borrows a crawler\'s user agent is denied. Only clients claiming to be a crawler cost a DNS lookup, rationed per client and in all, and each outcome is remembered in the counter store.',
            kind: StageKind::Rule,
            verdicts: [Action::Allow, Action::Deny],
            cost: StageCost::Dns,
            settings: ['rules.trusted_bots.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $claimed = array_values(array_filter(
            $this->bots,
            static fn (TrustedBot $bot): bool => $bot->isClaimedBy($visitor->userAgent),
        ));

        if ($claimed === []) {
            return null;
        }

        $ip = $visitor->ip;

        foreach ($claimed as $bot) {
            if ($this->counters->get($this->verifiedKey($bot, $ip)) > 0) {
                return Verdict::allow(Reason::TrustedBot, $bot->name);
            }
        }

        if ($this->counters->get($this->impostorKey($claimed, $ip)) > 0) {
            return $this->impostor($claimed, 'not verified recently');
        }

        if (! $this->withinBudget($ip)) {
            return null;
        }

        $hostname = $this->resolver->hostname($ip);

        if ($hostname !== null) {
            foreach ($claimed as $bot) {
                if ($bot->owns($hostname) && ForwardConfirmation::pointsBack($this->resolver, $hostname, $ip)) {
                    $this->counters->increment($this->verifiedKey($bot, $ip), $this->rememberVerified);

                    return Verdict::allow(Reason::TrustedBot, $bot->name);
                }
            }
        }

        $this->counters->increment($this->impostorKey($claimed, $ip), $this->rememberImpostors);

        return $this->impostor($claimed, 'rDNS '.($hostname ?? 'none'));
    }

    /**
     * Whether $ip was verified as one of the bots recently (within
     * $rememberVerified seconds). No DNS lookup: only what inspect()
     * remembered, so an edge firewall (EdgeSafety) never blocks a crawler
     * the site let through.
     */
    public function isVerified(string $ip): bool
    {
        $ip = IpAddress::canonical($ip);

        if ($ip === null) {
            return false;
        }

        foreach ($this->bots as $bot) {
            if ($this->counters->get($this->verifiedKey($bot, $ip)) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Count one fresh verification and say whether it may go ahead.
     */
    private function withinBudget(string $ip): bool
    {
        [$hits] = $this->minute->hit('bot-lookups', IpAddress::clientKey($ip, $this->ipv6Prefix));

        if ($hits > $this->lookupsPerClient) {
            return false;
        }

        if ($this->lookupsTotal === null) {
            return true;
        }

        [$hits] = $this->minute->hit('bot-lookups', 'all');

        return $hits <= $this->lookupsTotal;
    }

    /**
     * @param  list<TrustedBot>  $claimed
     */
    private function impostor(array $claimed, string $why): ?Verdict
    {
        if (! $this->denyImpostors) {
            return null;
        }

        $names = implode(', ', array_map(static fn (TrustedBot $bot): string => $bot->name, $claimed));

        return Verdict::deny(Reason::FakeTrustedBot, sprintf('claims %s, %s', $names, $why));
    }

    /**
     * Bot names come from the config and may contain any character, so they
     * are hashed together with the domains: editing a bot's domains starts
     * its verifications afresh.
     */
    private function verifiedKey(TrustedBot $bot, string $ip): string
    {
        return 'shieldon:bot:ok:'.self::fingerprint([$bot]).':'.$ip;
    }

    /**
     * Keyed by the claimed bots as well as the address, so an address that
     * failed as Googlebot may still verify as Bingbot. A client can dodge
     * this cache by changing the bots it claims, but each fresh claim still
     * spends its lookup budget.
     *
     * @param  list<TrustedBot>  $claimed
     */
    private function impostorKey(array $claimed, string $ip): string
    {
        return 'shieldon:bot:fake:'.self::fingerprint($claimed).':'.$ip;
    }

    /**
     * @param  list<TrustedBot>  $bots
     */
    private static function fingerprint(array $bots): string
    {
        $parts = array_map(
            static fn (TrustedBot $bot): string => $bot->name."\0".implode("\0", $bot->domains),
            $bots,
        );

        return substr(sha1(implode("\1", $parts)), 0, 16);
    }
}
