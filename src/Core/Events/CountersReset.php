<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

/**
 * Dispatched when an administrator starts the filter counts of an address
 * over (ResetCounters).
 */
final readonly class CountersReset
{
    public function __construct(public string $ip) {}
}
