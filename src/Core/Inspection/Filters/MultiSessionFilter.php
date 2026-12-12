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
use Shieldon\Core\Inspection\Resettable;
use Shieldon\Core\Inspection\StageDescription;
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
 * Passing a challenge empties the client's pool (reset()), as it starts
 * the counting filters over: the session that solved the CAPTCHA joins
 * first, and a client that keeps dropping its cookie is challenged again
 * after $limit more sessions.
 */
final readonly class MultiSessionFilter implements DescribedStage, Resettable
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

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'multi_session',
            name: 'Sessions per client',
            description: 'Challenges a client that opens more sessions than allowed, as bots dropping their cookies do. Needs the session middleware to run before Shieldon\'s; people behind one shared address share the limit. One counter write per request with a session.',
            kind: StageKind::Filter,
            verdicts: [Action::Challenge],
            cost: StageCost::Counters,
            settings: ['filters.multi_session.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        if ($visitor->sessionId === null || $visitor->sessionId === '') {
            return null;
        }

        $position = $this->counters->touch($this->pool($visitor), $visitor->sessionId, $this->window);

        if ($position <= $this->limit) {
            return null;
        }

        return Verdict::challenge(Reason::TooManySessions, null, [
            'limit' => $this->limit,
            'period' => $this->window,
        ]);
    }

    public function reset(Visitor $visitor): void
    {
        $this->counters->forgetPool($this->pool($visitor));
    }

    private function pool(Visitor $visitor): string
    {
        return 'shieldon:sessions:'.IpAddress::clientKey($visitor->ip, $this->ipv6Prefix);
    }
}
