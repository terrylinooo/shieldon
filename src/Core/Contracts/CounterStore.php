<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

/**
 * Short-lived state for behaviour filters.
 *
 * Keys and pool names are built by Shieldon from a fixed prefix, numbers and
 * IP addresses, so they only contain `[A-Za-z0-9_.:/-]`; a store that needs a
 * narrower alphabet must map them itself. Members (session ids) may contain
 * any characters.
 *
 * A store for production keeps every method atomic and, where the backend
 * allows, one round trip, so a filter costs at most one atomic write per
 * counter per request (Redis INCR + EXPIRE, cache add + increment, an
 * UPSERT). touch() orders members by when they joined but expires them by
 * when they were last seen; in Redis that is one Lua script over two sorted
 * sets (join time, last seen); in SQL a few single-row statements per
 * member, each atomic on its own. Concurrent touches of the same member
 * stay correct; while other members join or leave at the same moment, a
 * position may be off by one until the next touch.
 *
 * Every request that can trip a limit must see the same store. A store kept
 * in the PHP process starts empty on each PHP-FPM request.
 */
interface CounterStore
{
    /**
     * Atomically add one to a counter and return the new value.
     *
     * A missing or expired counter starts from zero and lives for at least
     * $ttl seconds from its creation. Callers put the time window in the key,
     * so a store may extend the expiry without changing the result.
     */
    public function increment(string $key, int $ttl): int;

    /**
     * The current value of a counter, or zero when it is missing or expired.
     */
    public function get(string $key): int;

    /**
     * Delete a counter. Deleting a missing counter is not an error.
     */
    public function forget(string $key): void;

    /**
     * Mark $member as present in $pool and return its 1-based position among
     * the members present, ordered by when they joined.
     *
     * A member that has not been touched for more than $ttl seconds leaves
     * the pool; when it comes back it joins at the end.
     */
    public function touch(string $pool, string $member, int $ttl): int;

    /**
     * Remove every member of a pool, so each joins it anew on its next
     * touch(). Forgetting a missing pool is not an error.
     */
    public function forgetPool(string $pool): void;
}
