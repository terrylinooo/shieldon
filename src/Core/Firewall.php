<?php

declare(strict_types=1);

namespace Shieldon\Core;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\TemporaryBans;

/**
 * The entry point every platform calls once per request.
 *
 * With TemporaryBans, a challenged visitor is also banned for a while, so
 * the stored rule (RuleListRule) keeps challenging them on later requests,
 * and the verdict returned says how long that ban lasts (`retry_after`).
 */
final readonly class Firewall
{
    public function __construct(
        private InspectionPipeline $pipeline,
        private ?EventDispatcherInterface $events = null,
        private ?TemporaryBans $temporaryBans = null,
    ) {}

    public function inspect(Visitor $visitor): Verdict
    {
        $verdict = $this->pipeline->inspect($visitor);

        if (! $verdict->isAllowed()) {
            $verdict = $this->temporaryBans?->record($visitor, $verdict) ?? $verdict;
            $this->events?->dispatch(new VisitorBlocked($visitor, $verdict));
        }

        return $verdict;
    }
}
