<?php

declare(strict_types=1);

namespace Shieldon\Core;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\TemporaryBans;

/**
 * The entry point every platform calls once per request.
 *
 * With TemporaryBans, a challenged visitor is also banned for a while, so
 * the stored rule (RuleListRule) keeps challenging them on later requests,
 * and the verdict returned says how long that ban lasts (`retry_after`).
 *
 * Events, for a blocked visitor only: IpBanned when a temporary ban is
 * stored, BanEscalated when RuleListRule made a ban permanent, then
 * VisitorBlocked. A visitor let through costs no event and no clock read.
 */
final readonly class Firewall
{
    /**
     * The release of this package, as tagged and listed in CHANGELOG.md.
     */
    public const VERSION = '3.0.0';

    public function __construct(
        private InspectionPipeline $pipeline,
        private ?EventDispatcherInterface $events = null,
        private ?TemporaryBans $temporaryBans = null,
        private Clock $clock = new SystemClock,
    ) {}

    public function inspect(Visitor $visitor): Verdict
    {
        $verdict = $this->pipeline->inspect($visitor);

        if ($verdict->isAllowed()) {
            return $verdict;
        }

        $ban = $this->temporaryBans?->ban($visitor, $verdict);

        if ($ban !== null) {
            $verdict = $this->temporaryBans->announce($verdict, $ban);
            $this->events?->dispatch(new IpBanned($ban, manual: false));
        }

        if ($this->events !== null) {
            $now = $this->clock->now();
            $attempts = $verdict->context[RuleListRule::ESCALATED] ?? null;

            if (is_int($attempts) && $verdict->reason !== null) {
                $this->events->dispatch(new BanEscalated($visitor, $verdict->reason, $attempts, $now));
            }

            $this->events->dispatch(new VisitorBlocked($visitor, $verdict, $now));
        }

        return $verdict;
    }
}
