<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Storage\Pool;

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
 * a small or medium site; PdoCounterStore keeps one row per member instead
 * and needs no lock. Members are stored as SHA-256 hashes (Pool), so
 * session ids never reach the cache.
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
        $key = self::poolKey($pool);

        return $this->locked($key, function () use ($key, $member, $ttl): int {
            $stored = $this->cache->get($key);
            [$members, $position] = Pool::touch(
                is_array($stored) ? $stored : [], $member, $this->clock->now()->getTimestamp(), $ttl,
            );

            // One second longer than a member's idle limit, so a member idle
            // exactly $ttl is still found, as the contract says.
            $this->cache->put($key, $members, $ttl + 1);

            return $position;
        });
    }

    /**
     * Under the pool's lock too, so a touch() that read the pool before
     * it was forgotten cannot write it back.
     */
    public function forgetPool(string $pool): void
    {
        $key = self::poolKey($pool);

        $this->locked($key, function () use ($key): null {
            $this->cache->forget($key);

            return null;
        });
    }

    private static function poolKey(string $pool): string
    {
        return 'shieldon:pool:'.$pool;
    }

    /**
     * Run $callback holding the pool's lock when the driver has locks. If the
     * lock cannot be had in time the pool is updated anyway: a lost update
     * only misplaces a visitor in the queue, while failing would take the
     * site down with the lock holder.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function locked(string $key, callable $callback): mixed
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
