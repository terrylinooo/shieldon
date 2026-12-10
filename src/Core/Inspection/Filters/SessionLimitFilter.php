<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Caps how many visitors are online at once; the rest wait in a queue.
 *
 * A visitor is online from their first request until $period seconds after
 * their last. Visitors are admitted in arrival order: the first $limit are
 * let through, later ones get a queue verdict whose `position` context says
 * how many visitors are ahead of them. As online visitors leave, queued
 * ones move up.
 *
 * Visitors are identified by session id, or by IP when they have none.
 * A new session id (after login, for instance) joins at the end.
 *
 * 2.x let in only $limit - 1 visitors; this filter lets in exactly $limit.
 */
final readonly class SessionLimitFilter implements Stage
{
    /**
     * @throws InvalidArgumentException when a number is below one.
     */
    public function __construct(
        private CounterStore $counters,
        private int $limit = 1000,
        private int $period = 300,
    ) {
        if ($limit < 1 || $period < 1) {
            throw new InvalidArgumentException('The online limit and period must be at least 1.');
        }
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $member = $visitor->sessionId !== null && $visitor->sessionId !== ''
            ? 'session:'.$visitor->sessionId
            : 'ip:'.$visitor->ip;

        $position = $this->counters->touch('shieldon:online', $member, $this->period);

        if ($position <= $this->limit) {
            return null;
        }

        return Verdict::queue(Reason::OnlineLimitReached, [
            'position' => $position - $this->limit,
            'limit' => $this->limit,
        ]);
    }
}
