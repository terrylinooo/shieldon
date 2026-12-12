<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\Resettable;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * Challenges clients that request pages too often.
 *
 * Each limit counts requests per client in a fixed window (a second, a
 * minute, an hour, a day); a request over any limit is challenged. Null
 * turns a limit off. Every request is counted in every window, so the
 * cost is one atomic increment per enabled limit.
 *
 * When several limits trip, the verdict reports the one that blocks the
 * client longest, so its `retry_after` is when every tripped window has
 * closed. Windows share the epoch as their origin, so that is the longest
 * tripped window. Context: `limit`, `period` (seconds) and `retry_after`
 * (seconds until that window closes).
 */
final readonly class FrequencyFilter implements DescribedStage, Resettable
{
    /**
     * @var list<array{Window, int, Reason}>
     */
    private array $limits;

    /**
     * @throws InvalidArgumentException when a limit is below one.
     */
    public function __construct(
        CounterStore $counters,
        Clock $clock,
        ?int $perSecond = null,
        ?int $perMinute = null,
        ?int $perHour = null,
        ?int $perDay = null,
        private int $ipv6Prefix = 64,
    ) {
        IpAddress::assertIpv6Prefix($ipv6Prefix);

        $limits = [];

        foreach ([
            [1, $perSecond, Reason::SecondlyLimit],
            [60, $perMinute, Reason::MinutelyLimit],
            [3600, $perHour, Reason::HourlyLimit],
            [86400, $perDay, Reason::DailyLimit],
        ] as [$seconds, $limit, $reason]) {
            if ($limit === null) {
                continue;
            }

            if ($limit < 1) {
                throw new InvalidArgumentException(sprintf('Frequency limits must be at least 1 or null, %d given.', $limit));
            }

            $limits[] = [new Window($counters, $clock, $seconds), $limit, $reason];
        }

        $this->limits = $limits;
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'frequency',
            name: 'Request frequency',
            description: 'Challenges a client (an IPv4 address or an IPv6 network) that sends more requests a second, a minute, an hour or a day than allowed. One counter write per limit on every request.',
            kind: StageKind::Filter,
            verdicts: [Action::Challenge],
            cost: StageCost::Counters,
            settings: ['filters.frequency.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $client = IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);
        $tripped = null;

        // Every window is counted, even after one trips, so each stays accurate.
        foreach ($this->limits as [$window, $limit, $reason]) {
            [$hits, $retryAfter] = $window->hit('frequency', $client);

            if ($hits > $limit && ($tripped === null || $retryAfter >= $tripped[3])) {
                $tripped = [$reason, $limit, $window->seconds, $retryAfter];
            }
        }

        if ($tripped === null) {
            return null;
        }

        [$reason, $limit, $period, $retryAfter] = $tripped;

        return Verdict::challenge($reason, null, [
            'limit' => $limit,
            'period' => $period,
            'retry_after' => $retryAfter,
        ]);
    }

    public function reset(Visitor $visitor): void
    {
        $client = IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);

        foreach ($this->limits as [$window]) {
            $window->forget('frequency', $client);
        }
    }
}
