<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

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
 */
final readonly class TrustedBotRule implements Stage
{
    /**
     * @var list<TrustedBot>
     */
    private array $bots;

    /**
     * @param  iterable<mixed>|null  $bots  TrustedBot instances; null for TrustedBot::defaults().
     *
     * @throws InvalidArgumentException when a list entry is not a TrustedBot.
     */
    public function __construct(
        private HostnameResolver $resolver,
        ?iterable $bots = null,
        private bool $denyImpostors = true,
    ) {
        $list = [];

        foreach ($bots ?? TrustedBot::defaults() as $bot) {
            if (! $bot instanceof TrustedBot) {
                throw new InvalidArgumentException(sprintf('Trusted bots must be %s instances.', TrustedBot::class));
            }

            $list[] = $bot;
        }

        $this->bots = $list;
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

        $hostname = $this->resolver->hostname($visitor->ip);

        if ($hostname !== null) {
            foreach ($claimed as $bot) {
                if ($bot->owns($hostname) && RdnsRule::pointsBack($this->resolver, $hostname, $visitor->ip)) {
                    return Verdict::allow(Reason::TrustedBot, $bot->name);
                }
            }
        }

        if (! $this->denyImpostors) {
            return null;
        }

        $names = implode(', ', array_map(static fn (TrustedBot $bot): string => $bot->name, $claimed));

        return Verdict::deny(Reason::FakeTrustedBot, sprintf('claims %s, rDNS %s', $names, $hostname ?? 'none'));
    }
}
