<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Shieldon\Core\Contracts\EdgeBlocklist;
use Throwable;

/**
 * Makes each edge firewall's list hold the site's permanent bans, and
 * nothing else: reconciliation, not a stream of changes.
 *
 * Each run works out what a provider should hold (DesiredBlocklist),
 * reads what it holds, and applies the difference in batches, removals
 * first so a full list has room (duplicate items the provider holds for
 * one entry, then entries that should not be there). Whatever went wrong last time (a
 * failed batch, an outage, a ban lifted or expired meanwhile, an entry
 * added or deleted by hand at the provider) is therefore put right by the
 * next run. Run it from a scheduled job, and after bans if you want them
 * at the edge sooner; one run at a time per list.
 *
 * It never throws: every failure is in its provider's result, and stops
 * that provider for this run only. It is not meant for the request path,
 * which an edge outage then never reaches.
 */
final readonly class EdgeSync
{
    /** @var array<string, EdgeBlocklist> */
    private array $edges;

    /**
     * @param  array<array-key, EdgeBlocklist>  $edges  Keyed by a name of your choice, such as "cloudflare" (EdgeProviders::fromSettings() gives them).
     *
     * @throws InvalidEdgeSetting when a name is empty or a number.
     */
    public function __construct(private DesiredBlocklist $desired, array $edges)
    {
        $keyed = [];

        foreach ($edges as $name => $edge) {
            if (is_int($name) || $name === '') {
                throw new InvalidEdgeSetting('An edge provider\'s name must not be empty or a number.');
            }

            $keyed[$name] = $edge;
        }

        $this->edges = $keyed;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->edges);
    }

    /**
     * Sync every provider; with $dryRun, only work out and report the
     * difference, changing nothing.
     *
     * @return array<string, EdgeSyncResult> Keyed by the provider's name.
     */
    public function run(bool $dryRun = false): array
    {
        $results = [];

        foreach ($this->edges as $name => $edge) {
            $results[$name] = $this->sync($name, $edge, $dryRun);
        }

        return $results;
    }

    private function sync(string $name, EdgeBlocklist $edge, bool $dryRun): EdgeSyncResult
    {
        $provider = 'unknown';

        try {
            $provider = $edge->provider();
            $desired = $this->desired->for($edge);
            $current = $edge->read();
        } catch (Throwable $e) {
            return new EdgeSyncResult($name, $provider, $dryRun, error: EdgeLog::describe($e));
        }

        $wanted = new EdgeSet($desired->entries);
        $toAdd = array_values(array_filter($desired->entries, static fn (EdgeEntry $entry): bool => ! $current->has($entry)));
        $toRemove = array_values(array_filter($current->entries(), static fn (EdgeEntry $entry): bool => ! $wanted->has($entry)));
        $unchanged = $current->count() - count($toRemove);

        $duplicates = $current->duplicates();

        $result = static fn (int $added, int $removed, EdgeSet $held, ?string $error = null): EdgeSyncResult => new EdgeSyncResult(
            $name, $provider, $dryRun, $toAdd, $toRemove, $added, $removed, $unchanged, $desired->excluded, $desired->overCap, count($duplicates), $error,
            array_map(static fn (EdgeEntry $entry): string => $entry->cidr, $held->entries()),
        );

        if ($dryRun) {
            return $result(0, 0, $current);
        }

        $added = 0;
        $removed = 0;

        try {
            $batch = max(1, $edge->batchSize());

            foreach (array_chunk($duplicates, $batch) as $chunk) {
                $current = $edge->apply($current->withDuplicates($chunk), [], []);
                $removed += count($chunk);
            }

            foreach (array_chunk($toRemove, $batch) as $chunk) {
                $current = $edge->apply($current, [], $chunk);
                $removed += count($chunk);
            }

            foreach (array_chunk($toAdd, $batch) as $chunk) {
                $current = $edge->apply($current, $chunk, []);
                $added += count($chunk);
            }
        } catch (Throwable $e) {
            return $result($added, $removed, $current, EdgeLog::describe($e));
        }

        return $result($added, $removed, $current);
    }
}
