<?php

declare(strict_types=1);

namespace Shieldon\Core;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * The entry point every platform calls once per request.
 */
final readonly class Firewall
{
    public function __construct(
        private InspectionPipeline $pipeline,
        private ?EventDispatcherInterface $events = null,
    ) {}

    public function inspect(Visitor $visitor): Verdict
    {
        $verdict = $this->pipeline->inspect($visitor);

        if (! $verdict->isAllowed()) {
            $this->events?->dispatch(new VisitorBlocked($visitor, $verdict));
        }

        return $verdict;
    }
}
