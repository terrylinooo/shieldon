<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * Caps how many visitors are online at once; the rest wait in a queue.
 *
 * A visitor is online from their first request until $period seconds after
 * their last. Visitors are admitted in arrival order: the first $limit are
 * let through, later ones get a queue verdict whose `position` context says
 * how many visitors are ahead of them. As online visitors leave, queued
 * ones move up.
 *
 * Visitors are identified by session id, or by client (an IPv4 address or
 * an IPv6 network of $ipv6Prefix bits) when they have none. A new session
 * id (after login, for instance) joins at the end.
 *
 * A session id is whatever the application's session layer hands out, and
 * frameworks start a fresh session for every request without a session
 * cookie. A bot that drops cookies therefore takes a new seat on every
 * request and can fill the pool from a handful of addresses, queueing every
 * real visitor; 2.x behaved the same. Run this filter behind the frequency
 * filter, and size the frequency limits with that in mind.
 *
 * 2.x let in only $limit - 1 visitors; this filter lets in exactly $limit.
 */
final readonly class SessionLimitFilter implements DescribedStage
{
    /**
     * @throws InvalidArgumentException when a number is below one.
     */
    public function __construct(
        private CounterStore $counters,
        private int $limit = 1000,
        private int $period = 300,
        private int $ipv6Prefix = 64,
    ) {
        IpAddress::assertIpv6Prefix($ipv6Prefix);

        if ($limit < 1 || $period < 1) {
            throw new InvalidArgumentException('The online limit and period must be at least 1.');
        }
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'session_limit',
            name: 'Online visitors',
            description: 'Lets a set number of visitors be online at once; the others wait in a queue and move up as visitors leave. Keep the frequency filter in front: a bot that drops its cookie takes a seat per request. One counter write per request.',
            kind: StageKind::Filter,
            verdicts: [Action::Queue],
            cost: StageCost::Counters,
            settings: ['filters.session_limit.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $member = $visitor->sessionId !== null && $visitor->sessionId !== ''
            ? 'session:'.$visitor->sessionId
            : 'ip:'.IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);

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
