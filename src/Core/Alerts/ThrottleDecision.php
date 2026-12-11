<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

/**
 * What AlertThrottle::hit() allows: whether to send this alert, and the
 * summaries of earlier windows to send first, oldest first.
 */
final readonly class ThrottleDecision
{
    /**
     * @param  list<Suppressed>  $summaries
     */
    public function __construct(
        public bool $send,
        public array $summaries = [],
    ) {}
}
