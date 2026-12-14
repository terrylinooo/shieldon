<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\SimpleCache;

use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Storage\Pool;

/**
 * A CounterStore in any PSR-16 cache.
 *
 * PSR-16 has no atomic increment: each update is a read followed by a
 * write, so requests racing on the same counter can lose a count. Use it
 * where requests for one client rarely overlap, or when no better store is
 * at hand; PdoCounterStore and the Laravel cache store are atomic.
 *
 * Only counters and pools live here. Rules, logs and settings must not be
 * evicted, which a cache is free to do, so they have no PSR-16 store.
 *
 * Cache keys are the prefix and a SHA-1 of the Shieldon key, so they stay
 * within the characters and the 64 bytes every PSR-16 cache accepts. Pool
 * members are stored as SHA-256 hashes (Pool), so session ids never reach
 * the cache.
 */
final readonly class SimpleCacheCounterStore implements CounterStore
{
    private const PREFIX = '/^[A-Za-z0-9_.]{0,16}\z/';

    /**
     * @throws InvalidArgumentException when the prefix is longer than 16 or has characters other than [A-Za-z0-9_.].
     */
    public function __construct(
        private CacheInterface $cache,
        private Clock $clock = new SystemClock,
        private string $prefix = 'shieldon.',
    ) {
        if (preg_match(self::PREFIX, $prefix) !== 1) {
            throw new InvalidArgumentException(sprintf('The cache key prefix must be up to 16 of [A-Za-z0-9_.], "%s" given.', $prefix));
        }
    }

    public function increment(string $key, int $ttl): int
    {
        $this->assertTtl($ttl);
        $now = $this->now();
        $cacheKey = $this->key('c', $key);
        [$value, $expires] = $this->counter($cacheKey, $now) ?? [0, $now + $ttl];

        $this->cache->set($cacheKey, [++$value, $expires], $expires - $now);

        return $value;
    }

    public function get(string $key): int
    {
        return $this->counter($this->key('c', $key), $this->now())[0] ?? 0;
    }

    public function forget(string $key): void
    {
        $this->cache->delete($this->key('c', $key));
    }

    public function touch(string $pool, string $member, int $ttl): int
    {
        $this->assertTtl($ttl);
        $now = $this->now();
        $cacheKey = $this->key('p', $pool);
        $stored = $this->cache->get($cacheKey);

        [$members, $position] = Pool::touch(is_array($stored) ? $stored : [], $member, $now, $ttl);

        // One second longer than a member's idle limit, so a member idle
        // exactly $ttl is still found, as the contract says.
        $this->cache->set($cacheKey, $members, $ttl + 1);

        return $position;
    }

    public function forgetPool(string $pool): void
    {
        $this->cache->delete($this->key('p', $pool));
    }

    /**
     * The live value and expiry of a counter, or null when it is missing,
     * expired or corrupt. The expiry is checked here as well as by the
     * cache, because a cache may round TTLs or keep entries a little longer.
     *
     * @return array{int, int}|null
     */
    private function counter(string $cacheKey, int $now): ?array
    {
        $stored = $this->cache->get($cacheKey);

        if (! is_array($stored) || ! is_int($stored[0] ?? null) || ! is_int($stored[1] ?? null) || $stored[1] <= $now) {
            return null;
        }

        return [$stored[0], $stored[1]];
    }

    private function key(string $kind, string $name): string
    {
        return $this->prefix.$kind.'.'.substr(hash('sha256', $name), 0, 40);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function assertTtl(int $ttl): void
    {
        if ($ttl < 1) {
            throw new InvalidArgumentException(sprintf('The TTL must be at least one second, %d given.', $ttl));
        }
    }
}
