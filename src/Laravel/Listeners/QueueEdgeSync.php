<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\ExpiredPruned;
use Shieldon\Core\Events\IpAllowed;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\IpUnbanned;
use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Throwable;

/**
 * Queues an edge sync when what the edge should block may have changed:
 * a permanent ban stored, escalated or lifted, an address allowed (it may
 * have been banned), the allow list or an edge setting changed (from the
 * panel's Edge firewalls page, say), expired rules deleted.
 *
 * Temporary bans, and bans a stage asked for with an expiry (the
 * honeypot's), are never pushed, so they queue nothing. One job is
 * queued at a time, delayed by shieldon.edge.delay seconds: the bans that
 * come before it runs go in the same run. The listener runs during the
 * request and never throws into it; a failure to queue is reported, and
 * the scheduled shieldon:edge-sync catches up.
 */
final readonly class QueueEdgeSync
{
    /**
     * The cache key that says a job is queued and has not started.
     */
    public const PENDING = 'shieldon:edge-sync:pending';

    /**
     * The setting whose change can take a ban off the edge.
     */
    private const ALLOW_LIST = 'rules.ip.allow';

    public function __construct(
        private EdgeSetup $setup,
        private Bus $bus,
        private CacheFactory $cache,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(IpBanned|IpUnbanned|IpAllowed|BanEscalated|ExpiredPruned|SettingsUpdated $event): void
    {
        $relevant = match (true) {
            $event instanceof IpBanned => DesiredBlocklist::pushes($event->rule),
            $event instanceof IpUnbanned => $event->rule->type === RuleType::Deny,
            $event instanceof ExpiredPruned => $event->rules > 0,
            $event instanceof SettingsUpdated => self::touchesEdge([...$event->stored, ...$event->forgotten]),
            default => true,
        };

        if (! $relevant) {
            return;
        }

        try {
            if ($this->setup->syncOnChange()) {
                $this->queue($this->setup->delay());
            }
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }

    /**
     * Queue a sync in $delay seconds, unless one is queued and has not
     * started, and say whether this call queued it.
     */
    public function queue(int $delay): bool
    {
        if (! $this->setup->enabled()) {
            return false;
        }

        // Held until the job starts, or for a while after its delay should
        // the queue lose it.
        if (! $this->cache->store()->add(self::PENDING, 1, $delay + SyncEdgeFirewall::RETRY_AFTER * 10)) {
            return false;
        }

        [$connection, $queue] = $this->setup->queue();

        try {
            $this->bus->dispatch(new SyncEdgeFirewall($delay, $connection, $queue));
        } catch (Throwable $e) {
            $this->cache->store()->forget(self::PENDING);

            throw $e;
        }

        return true;
    }

    /**
     * Whether a change of these settings can change what the edge holds:
     * the allow list, or any edge setting.
     *
     * @param  list<string>  $keys
     */
    private static function touchesEdge(array $keys): bool
    {
        foreach ($keys as $key) {
            if ($key === self::ALLOW_LIST || str_starts_with($key, 'edge.')) {
                return true;
            }
        }

        return false;
    }
}
