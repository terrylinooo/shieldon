<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Edge;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Laravel\Support\Options;

/**
 * Runs the edge sync one at a time: shieldon:edge-sync and the queued
 * SyncEdgeFirewall job share a lock in the cache store named by
 * shieldon.edge.lock_store (the default store when null), so two runs
 * never repeat each other's changes or race a provider's lock token. A
 * store without locks (the file store before Laravel had them, a custom
 * one) runs without it.
 *
 * A dry run changes nothing and takes no lock.
 */
final readonly class EdgeRunner
{
    public const LOCK = 'shieldon:edge-sync';

    /**
     * Seconds the lock is held at most, should a run die holding it. A
     * run polls a provider for two minutes at most per batch.
     */
    public const LOCK_SECONDS = 1800;

    public function __construct(
        private EdgeSetup $setup,
        private CacheFactory $cache,
        private Config $config,
    ) {}

    /**
     * @return array<string, EdgeSyncResult>|null Keyed by provider name; null when another run holds the lock.
     *
     * @throws InvalidEdgeSetting when the cap, never_block or the allow list is malformed.
     */
    public function run(bool $dryRun): ?array
    {
        $dryRun = $dryRun || $this->setup->dryRun();

        if ($dryRun) {
            return ($this->setup->action())(true);
        }

        $name = Options::from($this->config, 'edge')->nullableString('lock_store');
        $store = $this->cache->store($name === '' ? null : $name)->getStore();

        if (! $store instanceof LockProvider) {
            return ($this->setup->action())(false);
        }

        $lock = $store->lock(self::LOCK, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return null;
        }

        try {
            return ($this->setup->action())(false);
        } finally {
            $lock->release();
        }
    }
}
