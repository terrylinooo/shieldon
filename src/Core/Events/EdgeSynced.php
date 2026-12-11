<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Edge\EdgeSyncResult;

/**
 * Dispatched after the bans were pushed to the edge firewalls (SyncEdge),
 * or a dry run worked out what would be pushed.
 */
final readonly class EdgeSynced
{
    /**
     * @param  array<string, EdgeSyncResult>  $results  Keyed by the provider's name.
     */
    public function __construct(
        public array $results,
        public bool $dryRun,
    ) {}

    public function succeeded(): bool
    {
        foreach ($this->results as $result) {
            if (! $result->succeeded()) {
                return false;
            }
        }

        return true;
    }
}
