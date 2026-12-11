<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Jobs;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Laravel\Edge\EdgeRunner;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Listeners\QueueEdgeSync;

/**
 * Pushes the permanent bans to the edge firewalls off the request path,
 * queued by QueueEdgeSync a few seconds after a ban or an unban.
 *
 * It runs the whole reconciliation (shieldon:edge-sync), so whatever it
 * misses the next run puts right; it is never retried. When another sync
 * holds the lock (it may have read the rules before the change), it
 * queues a new job RETRY_AFTER seconds later, unless a ban has queued one
 * since. It does not release itself: with one try, a released job would
 * fail on its next pickup instead of running. A provider that failed is
 * reported to the exception handler, with the safe message of its
 * result.
 */
final class SyncEdgeFirewall implements ShouldQueue
{
    /**
     * Seconds before it tries again while another sync runs.
     */
    public const RETRY_AFTER = 30;

    public int $tries = 1;

    /**
     * @param  int  $delay  Seconds before it runs, so a burst of bans goes in one run.
     */
    public function __construct(
        public int $delay = 0,
        public ?string $connection = null,
        public ?string $queue = null,
    ) {}

    public function handle(EdgeSetup $setup, EdgeRunner $runner, CacheFactory $cache, QueueEdgeSync $queue, ExceptionHandler $exceptions): void
    {
        // A ban from now on queues a new job: this one may have read the
        // rules already.
        $cache->store()->forget(QueueEdgeSync::PENDING);

        if (! $setup->enabled()) {
            return;
        }

        $results = $runner->run(false);

        if ($results === null) {
            $queue->queue(self::RETRY_AFTER);

            return;
        }

        foreach ($results as $result) {
            if ($result->error !== null) {
                $exceptions->report(EdgeSyncFailed::unexpected($result->provider, sprintf('the sync of "%s" failed: %s', $result->name, $result->error)));
            }
        }
    }
}
