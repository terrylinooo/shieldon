<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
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
 * Context: `limit`, `period` (seconds) and `retry_after` (seconds until the
 * window that tripped closes).
 */
final readonly class FrequencyFilter implements Stage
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

    public function inspect(Visitor $visitor): ?Verdict
    {
        $client = IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);
        $verdict = null;

        foreach ($this->limits as [$window, $limit, $reason]) {
            [$hits, $retryAfter] = $window->hit('frequency', $client);

            if ($verdict === null && $hits > $limit) {
                $verdict = Verdict::challenge($reason, null, [
                    'limit' => $limit,
                    'period' => $window->seconds,
                    'retry_after' => $retryAfter,
                ]);
            }
        }

        return $verdict;
    }
}
