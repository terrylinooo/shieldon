<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Core\Http\ProxyRanges;
use Throwable;

/**
 * The edge ranges shieldon:edge-ranges refreshed, in the "files" table
 * (shieldon_files, one row per edge), so every server behind a load
 * balancer trusts the same copy; the ranges Shieldon ships otherwise.
 *
 * A request never reads the table: the copy is kept in the settings cache
 * store for the settings' cache_ttl (a miss reads the table once and adds
 * it), and a refresh writes the new copy into the cache at once. The
 * object also keeps what it read for MEMORY_SECONDS, so a long-running
 * worker (Octane, a queue worker) reads the cache at most that often and
 * still picks up a refresh. Reading never throws: a copy that cannot be
 * read or used falls back to the shipped ranges, with the problem.
 */
final class EdgeRangesStore
{
    public const PREFIX = 'edge-ranges.';

    public const CACHE_KEY = 'shieldon:edge-ranges:';

    public const MEMORY_SECONDS = 60;

    /** @var array<string, array{ProxyRanges, int}> */
    private array $memory = [];

    /**
     * @param  ?Cache  $cache  Where the copy is cached for $ttl seconds; null reads the table every time.
     */
    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly Clock $clock,
        private readonly ?Cache $cache = null,
        private readonly int $ttl = 3600,
        private readonly ?string $connection = null,
        private readonly string $table = 'shieldon_files',
    ) {}

    /**
     * The ranges in force for $edge: the stored copy, or the shipped ones.
     */
    public function ranges(TrustedEdge $edge): ProxyRanges
    {
        $now = $this->clock->now()->getTimestamp();
        [$ranges, $until] = $this->memory[$edge->value] ?? [null, 0];

        if ($ranges instanceof ProxyRanges && $now < $until) {
            return $ranges;
        }

        $ranges = $this->load($edge);
        $this->memory[$edge->value] = [$ranges, $now + self::MEMORY_SECONDS];

        return $ranges;
    }

    /**
     * Store $ranges as $edge's copy, and put it in the cache over the old
     * one, so the servers sharing the cache use it on their next read.
     * $edited is the date an administrator changed them by hand, if they
     * did.
     *
     * @param  list<string>  $ranges
     *
     * @throws InvalidArgumentException when a range is invalid.
     */
    public function put(TrustedEdge $edge, array $ranges, string $updated, string $source, ?string $edited = null): ProxyRanges
    {
        $data = EdgeRanges::toArray($edge, $ranges, $updated, $source, $edited);

        $content = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        try {
            $this->query()->upsert([[
                'name' => self::PREFIX.$edge->value,
                'type' => 'application/json',
                'content' => $content,
                'updated_at' => $this->clock->now()->getTimestamp(),
            ]], ['name'], ['type', 'content', 'updated_at']);
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('The ranges could not be stored in the files table (%s: %s): run "php artisan migrate" if it is missing.', get_debug_type($e), $e->getMessage()), 0, $e);
        }

        if ($this->cache !== null) {
            try {
                $this->cache->put(self::CACHE_KEY.$edge->value, ['data' => $data], $this->ttl);
            } catch (Throwable $e) {
                try {
                    // A store that is down fails here too; the message below
                    // still has to say the database copy is in place.
                    $this->cache->forget(self::CACHE_KEY.$edge->value);
                } catch (Throwable) {
                }

                throw new RuntimeException(sprintf('The ranges are stored in the files table, but the settings cache store could not take them (%s: %s): check that store.', get_debug_type($e), $e->getMessage()), 0, $e);
            }
        }

        unset($this->memory[$edge->value]);

        return EdgeRanges::fromArray($edge, $data);
    }

    /**
     * Delete $edge's copy, so the ranges Shieldon ships apply again, and
     * cache "no copy" over it for every server sharing the cache.
     *
     * @throws RuntimeException when the table or the cache cannot be written.
     */
    public function forget(TrustedEdge $edge): ProxyRanges
    {
        try {
            $this->query()->where('name', self::PREFIX.$edge->value)->delete();
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('The ranges could not be deleted from the files table (%s: %s): run "php artisan migrate" if it is missing.', get_debug_type($e), $e->getMessage()), 0, $e);
        }

        try {
            $this->cache?->put(self::CACHE_KEY.$edge->value, ['data' => null], $this->ttl);
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('The ranges are deleted from the files table, but the settings cache store could not take the change (%s: %s): check that store.', get_debug_type($e), $e->getMessage()), 0, $e);
        }

        unset($this->memory[$edge->value]);

        return EdgeRanges::shipped($edge);
    }

    private function load(TrustedEdge $edge): ProxyRanges
    {
        try {
            $data = $this->stored($edge);
        } catch (Throwable $e) {
            return EdgeRanges::shipped($edge, sprintf(
                'the refreshed ranges in the %s table cannot be read (%s); the ranges Shieldon ships are used instead',
                $this->table,
                get_debug_type($e),
            ));
        }

        if ($data === null) {
            return EdgeRanges::shipped($edge);
        }

        try {
            return EdgeRanges::fromArray($edge, $data);
        } catch (InvalidArgumentException $e) {
            return EdgeRanges::shipped($edge, sprintf(
                'the refreshed ranges in the %s table could not be used (%s); the ranges Shieldon ships are used instead',
                $this->table,
                $e->getMessage(),
            ));
        }
    }

    /**
     * The stored copy as an array, null when there is none; from the
     * cache when it holds one.
     */
    private function stored(TrustedEdge $edge): mixed
    {
        $key = self::CACHE_KEY.$edge->value;
        $cached = $this->cache?->get($key);

        // Anything but what is written below (a corrupt entry) is read again.
        if (is_array($cached) && array_key_exists('data', $cached)) {
            return $cached['data'];
        }

        $content = $this->query()->where('name', self::PREFIX.$edge->value)->value('content');
        // A row that is not JSON is kept as false, which fromArray() refuses.
        $data = is_string($content) ? (json_decode($content, true) ?? false) : null;

        // add() leaves a copy a refresh wrote meanwhile in place. "No copy"
        // is cached too, so a site that never refreshes reads the table
        // once per cache lifetime, not on every request.
        $this->cache?->add($key, ['data' => $data], $this->ttl);

        return $data;
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
