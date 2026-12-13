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
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\RequestedBans;
use Shieldon\Core\Rules\TemporaryBans;

/**
 * The entry point every platform calls once per request.
 *
 * With TemporaryBans, a challenged visitor is also banned for a while, so
 * the stored rule (RuleListRule) keeps challenging them on later requests,
 * and the verdict returned says how long that ban lasts (`retry_after`).
 * With RequestedBans, a visitor denied by a stage that asks for a ban
 * (the honeypot) is banned as it asks, and `retry_after` says until when.
 *
 * Events, for a blocked visitor only: IpBanned when a temporary or a
 * requested ban is stored, BanEscalated when RuleListRule made a ban permanent, then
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
        private ?RequestedBans $requestedBans = null,
    ) {}

    public function inspect(Visitor $visitor): Verdict
    {
        return $this->settle($visitor, $this->pipeline->inspect($visitor));
    }

    /**
     * A second look by one stage at a visitor the pipeline already let
     * through, when something the stage could not know then has come to
     * light (the scanner probes: the route that was to serve the path
     * answered 404). Only $stage runs, so no other stage counts the
     * request twice; a verdict it returns is stored, announced and
     * dispatched as inspect() does. $previous is the verdict inspect()
     * gave the visitor: unless it is undecided (every stage passed), a
     * stage decided, an allow too (an allow list, a trusted crawler, a
     * stage of the app letting its monitoring in), and it is returned as
     * it is, $stage never run.
     */
    public function inspectWith(Stage $stage, Visitor $visitor, Verdict $previous): Verdict
    {
        if (! $previous->undecided) {
            return $previous;
        }

        return $this->settle($visitor, $stage->inspect($visitor) ?? Verdict::undecided());
    }

    private function settle(Visitor $visitor, Verdict $verdict): Verdict
    {
        if ($verdict->isAllowed()) {
            return $verdict;
        }

        $ban = $this->temporaryBans?->ban($visitor, $verdict);

        if ($ban !== null) {
            $verdict = $this->temporaryBans->announce($verdict, $ban);
            $this->events?->dispatch(new IpBanned($ban, manual: false));
        }

        $requested = $this->requestedBans?->ban($visitor, $verdict);

        if ($requested !== null) {
            $verdict = $this->requestedBans->announce($verdict, $requested);
            $this->events?->dispatch(new IpBanned($requested, manual: false));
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
