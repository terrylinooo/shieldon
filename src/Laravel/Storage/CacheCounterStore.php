<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;

/**
 * A CounterStore kept in a Laravel cache store, so counters are shared by
 * every PHP-FPM request and every worker that uses the same store.
 *
 * Counters use Cache::add() followed by Cache::increment(), which is atomic
 * on the redis, memcached and database drivers and keeps the counter's
 * expiry. The file driver is fine on a single server; the array driver
 * lives for one request only and so counts nothing under PHP-FPM.
 *
 * Pools (touch) are one cache entry holding every active member, rewritten
 * under a cache lock on each touch. That is enough for the session limit of
 * a small or medium site; the dedicated Redis and SQL stores of the storage
 * layer do it in one round trip.
 */
final readonly class CacheCounterStore implements CounterStore
{
    private const LOCK_SECONDS = 5;

    public function __construct(
        private Repository $cache,
        private Clock $clock,
    ) {}

    public function increment(string $key, int $ttl): int
    {
        $this->assertTtl($ttl);

        if ($this->cache->add($key, 1, $ttl)) {
            return 1;
        }

        $value = $this->cache->increment($key);

        // The counter expired between add() and increment(). Some drivers
        // (memcached) then fail, others (redis, file) create it without an
        // expiry, which would make it count forever: start it again properly.
        if (! is_int($value) || $value <= 1) {
            $this->cache->put($key, 1, $ttl);

            return 1;
        }

        return $value;
    }

    public function get(string $key): int
    {
        $value = $this->cache->get($key);

        return is_numeric($value) ? (int) $value : 0;
    }

    public function forget(string $key): void
    {
        $this->cache->forget($key);
    }

    public function touch(string $pool, string $member, int $ttl): int
    {
        $this->assertTtl($ttl);
        $key = 'shieldon:pool:'.$pool;

        return $this->locked($key, function () use ($key, $member, $ttl): int {
            $now = $this->clock->now()->getTimestamp();
            $stored = $this->cache->get($key);
            $members = [];
            $position = 0;
            $found = 0;

            foreach (is_array($stored) ? $stored : [] as $id => $seen) {
                if (! is_int($seen) || $now - $seen > $ttl) {
                    continue;
                }

                $members[$id] = $seen;
                $position++;

                if ((string) $id === $member) {
                    $found = $position;
                }
            }

            // Updating an existing key keeps its place, so order stays by arrival.
            $members[$member] = $now;
            // One second longer than a member's idle limit, so a member idle
            // exactly $ttl is still found, as the contract says.
            $this->cache->put($key, $members, $ttl + 1);

            return $found > 0 ? $found : $position + 1;
        });
    }

    /**
     * Run $callback holding the pool's lock when the driver has locks. If the
     * lock cannot be had in time the pool is updated anyway: a lost update
     * only misplaces a visitor in the queue, while failing would take the
     * site down with the lock holder.
     *
     * @param  callable(): int  $callback
     */
    private function locked(string $key, callable $callback): int
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        try {
            return $store->lock($key.':lock', self::LOCK_SECONDS)->block(self::LOCK_SECONDS, $callback);
        } catch (LockTimeoutException) {
            return $callback();
        }
    }

    private function assertTtl(int $ttl): void
    {
        if ($ttl < 1) {
            throw new InvalidArgumentException(sprintf('The TTL must be at least one second, %d given.', $ttl));
        }
    }
}
