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
 * Challenges clients that keep requesting pages without a Referer.
 *
 * People arrive without a Referer, then follow links that send one; a
 * scraper that fetches URLs directly never does. Requests without a Referer
 * are counted per client; more than $limit within $window seconds are
 * challenged.
 *
 * Unlike 2.x, there is no "seconds since the last visit" exemption: that
 * needed a timestamp per IP and a second write on every request.
 */
final readonly class RefererFilter implements DescribedStage, Resettable
{
    private Window $window;

    /**
     * @throws InvalidArgumentException when a number is below one.
     */
    public function __construct(
        CounterStore $counters,
        Clock $clock,
        private int $limit = 10,
        int $window = 3600,
        private int $ipv6Prefix = 64,
    ) {
        IpAddress::assertIpv6Prefix($ipv6Prefix);

        if ($limit < 1) {
            throw new InvalidArgumentException(sprintf('The referer limit must be at least 1, %d given.', $limit));
        }

        $this->window = new Window($counters, $clock, $window);
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'referer',
            name: 'Referer',
            description: 'Challenges clients that keep requesting pages without a Referer header, as scrapers fetching URLs directly do. One counter write per request without one.',
            kind: StageKind::Filter,
            verdicts: [Action::Challenge],
            cost: StageCost::Counters,
            settings: ['filters.referer.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        if (trim($visitor->header('referer') ?? '') !== '') {
            return null;
        }

        [$hits, $retryAfter] = $this->window->hit('referer', IpAddress::clientKey($visitor->ip, $this->ipv6Prefix));

        if ($hits <= $this->limit) {
            return null;
        }

        return Verdict::challenge(Reason::MissingReferer, null, [
            'limit' => $this->limit,
            'period' => $this->window->seconds,
            'retry_after' => $retryAfter,
        ]);
    }

    public function reset(Visitor $visitor): void
    {
        $this->window->forget('referer', IpAddress::clientKey($visitor->ip, $this->ipv6Prefix));
    }
}
