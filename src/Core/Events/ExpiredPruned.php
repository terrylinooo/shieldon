<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

/**
 * Dispatched after a clean-up (PruneExpired).
 */
final readonly class ExpiredPruned
{
    /**
     * @param  int  $rules  Expired rules deleted.
     * @param  int  $logs  Log entries deleted for being older than the retention.
     */
    public function __construct(
        public int $rules,
        public int $logs,
    ) {}
}
