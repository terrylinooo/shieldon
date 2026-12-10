<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

/**
 * The pool arithmetic of CounterStore::touch() for stores that keep a pool
 * as one array of members in the order they joined, mapped to when they
 * were last seen.
 *
 * Members are kept as SHA-256 hashes of the ids given, so the session ids
 * of a session limit never reach the cache, as PdoCounterStore never
 * writes them to its database.
 *
 * Public API for store implementations (Shieldon's own and third-party
 * ones), covered by semantic versioning.
 */
final class Pool
{
    /**
     * Drop members idle longer than $ttl, mark $member (by its hash) as seen
     * at $now, and return the updated pool with $member's 1-based position.
     *
     * Entries that are not timestamps (a corrupt cache entry) are dropped.
     *
     * @param  array<array-key, mixed>  $members
     * @return array{array<array-key, int>, int}
     */
    public static function touch(array $members, string $member, int $now, int $ttl): array
    {
        $member = hash('sha256', $member);
        $kept = [];
        $position = 0;
        $found = 0;

        foreach ($members as $id => $seen) {
            if (! is_int($seen) || $now - $seen > $ttl) {
                continue;
            }

            $kept[(string) $id] = $seen;
            $position++;

            if ((string) $id === $member) {
                $found = $position;
            }
        }

        // Updating an existing key keeps its place, so order stays by arrival.
        $kept[$member] = $now;

        return [$kept, $found > 0 ? $found : $position + 1];
    }
}
