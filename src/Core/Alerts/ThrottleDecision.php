<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

/**
 * What AlertThrottle::hit() allows: whether to send this alert, and a
 * summary of the previous window to send first, if one is due.
 */
final readonly class ThrottleDecision
{
    public function __construct(
        public bool $send,
        public ?Suppressed $summary = null,
    ) {}
}
