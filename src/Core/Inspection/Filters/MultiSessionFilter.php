<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * Challenges clients that open many sessions.
 *
 * A browser keeps its session cookie; a bot that drops cookies starts a new
 * session on every request. Sessions active within the last $window seconds
 * are tracked per client; a session beyond the first $limit is challenged.
 * Visitors without a session are left alone (the 2.x "session" filter).
 *
 * Many people behind one NAT share an address, so keep the limit generous
 * or leave this filter off for such audiences.
 *
 * Unlike the counting filters it is not Resettable: a CounterStore cannot
 * take one member out of a pool, so passing a challenge does not clear it,
 * and a client over the limit stays challenged until enough of its
 * sessions have been idle for $window seconds.
 */
final readonly class MultiSessionFilter implements Stage
{
    /**
     * @throws InvalidArgumentException when a number is below one.
     */
    public function __construct(
        private CounterStore $counters,
        private int $limit = 5,
        private int $window = 3600,
        private int $ipv6Prefix = 64,
    ) {
        IpAddress::assertIpv6Prefix($ipv6Prefix);

        if ($limit < 1 || $window < 1) {
            throw new InvalidArgumentException('The session limit and window must be at least 1.');
        }
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        if ($visitor->sessionId === null || $visitor->sessionId === '') {
            return null;
        }

        $position = $this->counters->touch(
            'shieldon:sessions:'.IpAddress::clientKey($visitor->ip, $this->ipv6Prefix),
            $visitor->sessionId,
            $this->window,
        );

        if ($position <= $this->limit) {
            return null;
        }

        return Verdict::challenge(Reason::TooManySessions, null, [
            'limit' => $this->limit,
            'period' => $this->window,
        ]);
    }
}
