<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use InvalidArgumentException;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;

/**
 * A CounterStore that lives in the current PHP process.
 *
 * Good for tests and for long-running servers (Octane, RoadRunner, Swoole)
 * with a single worker. Under PHP-FPM every request starts empty, so the
 * filters never trip; use a shared store there.
 *
 * Expired counters are dropped when read and swept every SWEEP_EVERY writes,
 * so memory stays bounded by the number of active visitors. touch() walks the
 * whole pool, which is fine in memory but not a model for a shared store.
 */
final class InMemoryCounterStore implements CounterStore
{
    private const SWEEP_EVERY = 1000;

    /**
     * @var array<string, array{value: int, expires: int}>
     */
    private array $counters = [];

    /**
     * Members in the order they joined, mapped to when they were last seen.
     *
     * @var array<string, array<string, int>>
     */
    private array $pools = [];

    /**
     * The TTL each pool was last touched with, for sweeping.
     *
     * @var array<string, int>
     */
    private array $poolTtls = [];

    private int $writes = 0;

    public function __construct(private readonly Clock $clock = new SystemClock) {}

    public function increment(string $key, int $ttl): int
    {
        $this->assertTtl($ttl);
        $now = $this->now();
        $this->countWrite($now);

        if (! isset($this->counters[$key]) || $this->counters[$key]['expires'] <= $now) {
            $this->counters[$key] = ['value' => 0, 'expires' => $now + $ttl];
        }

        return ++$this->counters[$key]['value'];
    }

    public function get(string $key): int
    {
        $counter = $this->counters[$key] ?? null;

        if ($counter === null) {
            return 0;
        }

        if ($counter['expires'] <= $this->now()) {
            unset($this->counters[$key]);

            return 0;
        }

        return $counter['value'];
    }

    public function forget(string $key): void
    {
        unset($this->counters[$key]);
    }

    public function touch(string $pool, string $member, int $ttl): int
    {
        $this->assertTtl($ttl);
        $now = $this->now();
        $this->countWrite($now);
        $members = $this->pools[$pool] ?? [];
        $position = 0;
        $found = 0;

        foreach ($members as $id => $seen) {
            if ($now - $seen > $ttl) {
                unset($members[$id]);

                continue;
            }

            $position++;

            if ((string) $id === $member) {
                $found = $position;
            }
        }

        $members[$member] = $now;
        $this->pools[$pool] = $members;
        $this->poolTtls[$pool] = $ttl;

        return $found > 0 ? $found : $position + 1;
    }

    private function countWrite(int $now): void
    {
        if (++$this->writes % self::SWEEP_EVERY === 0) {
            $this->sweep($now);
        }
    }

    private function sweep(int $now): void
    {
        foreach ($this->counters as $key => $counter) {
            if ($counter['expires'] <= $now) {
                unset($this->counters[$key]);
            }
        }

        foreach ($this->pools as $pool => $members) {
            $ttl = $this->poolTtls[$pool];
            $members = array_filter($members, static fn (int $seen): bool => $now - $seen <= $ttl);

            if ($members === []) {
                unset($this->pools[$pool], $this->poolTtls[$pool]);
            } else {
                $this->pools[$pool] = $members;
            }
        }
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
