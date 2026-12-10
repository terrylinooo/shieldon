<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Events\CountersReset;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Visitor;

/**
 * An administrator starts the filter counts of an IP address over, as a
 * solved challenge does (ResolveChallenge): every Resettable stage forgets
 * what it counted for the address's client (the address, or its IPv6
 * network) in its current windows.
 *
 * Stored rules are not touched; UnbanIp lifts a ban.
 */
final readonly class ResetCounters
{
    public function __construct(
        private InspectionPipeline $pipeline,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function __invoke(string $ip): void
    {
        $visitor = new Visitor($ip);

        $this->pipeline->reset($visitor);
        $this->events?->dispatch(new CountersReset($visitor->ip));
    }
}
