<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Storage\EdgeStateValues;

/**
 * An EdgeStateRepository on a Laravel database connection: the last run
 * of each provider in "edge_syncs", the entries it holds in
 * "edge_entries", brought up to date by their difference.
 */
final readonly class DatabaseEdgeStateRepository implements EdgeStateRepository
{
    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $syncs = 'shieldon_edge_syncs',
        private string $entries = 'shieldon_edge_entries',
    ) {}

    public function record(EdgeSyncResult $result, DateTimeImmutable $at): void
    {
        $name = EdgeStateValues::assertName($result->name);

        if ($result->dryRun) {
            return;
        }

        $record = EdgeSyncRecord::fromResult($result, $at);

        $this->connection()->transaction(function () use ($name, $record, $result): void {
            $this->table($this->syncs)->upsert([[
                'name' => $name,
                'provider' => $record->provider,
                'synced_at' => $record->syncedAt->getTimestamp(),
                'added' => $record->added,
                'removed' => $record->removed,
                'unchanged' => $record->unchanged,
                'duplicates' => $record->duplicates,
                'over_cap' => $record->overCap,
                'held' => $record->held,
                'excluded' => EdgeStateValues::encodeExcluded($record->excluded),
                'error' => $record->error,
            ]], ['name'], ['provider', 'synced_at', 'added', 'removed', 'unchanged', 'duplicates', 'over_cap', 'held', 'excluded', 'error']);

            if ($result->held !== null) {
                $this->replaceHeld($name, $result->held);
            }
        });
    }

    public function syncs(): array
    {
        $records = [];

        foreach ($this->table($this->syncs)->orderBy('name')->get() as $row) {
            $row = (array) $row;
            $records[] = new EdgeSyncRecord(
                (string) $row['name'],
                (string) $row['provider'],
                Timestamp::at((int) $row['synced_at']),
                (int) $row['added'],
                (int) $row['removed'],
                (int) $row['unchanged'],
                (int) $row['duplicates'],
                EdgeStateValues::decodeExcluded((string) $row['excluded']),
                (int) $row['over_cap'],
                $row['error'] === null ? null : (string) $row['error'],
                $row['held'] === null ? null : (int) $row['held'],
            );
        }

        return $records;
    }

    public function holders(array $cidrs): array
    {
        $holders = [];

        foreach (array_chunk(array_values(array_unique($cidrs)), EdgeStateValues::CHUNK) as $chunk) {
            foreach ($this->table($this->entries)->whereIn('cidr', $chunk)->get(['name', 'cidr']) as $row) {
                $holders[(string) $row->cidr][] = (string) $row->name;
            }
        }

        return EdgeStateValues::sorted($holders);
    }

    public function entries(string $name, string $search = '', int $limit = 100, int $offset = 0): array
    {
        $query = $this->matching($name, $search);

        return $query === null ? [] : array_values(array_map('strval', $query->orderBy('cidr')->limit(max(0, $limit))->offset(max(0, $offset))->pluck('cidr')->all()));
    }

    public function countEntries(string $name, string $search = ''): int
    {
        return $this->matching($name, $search)?->count() ?? 0;
    }

    /**
     * The entries of $name that match $search; null when none can.
     */
    private function matching(string $name, string $search): ?Builder
    {
        $search = EdgeStateValues::search($search);

        if ($search === null) {
            return null;
        }

        $query = $this->table($this->entries)->where('name', $name);

        return $search === '' ? $query : $query->where('cidr', 'like', '%'.$search.'%');
    }

    public function keepOnly(array $names): void
    {
        $this->connection()->transaction(function () use ($names): void {
            foreach ([$this->syncs, $this->entries] as $table) {
                $this->table($table)->whereNotIn('name', array_values(array_unique($names)))->delete();
            }
        });
    }

    /**
     * @param  list<string>  $held
     */
    private function replaceHeld(string $name, array $held): void
    {
        $stored = array_values(array_map('strval', $this->table($this->entries)->where('name', $name)->pluck('cidr')->all()));
        [$delete, $insert] = EdgeStateValues::diff($stored, $held);

        foreach (array_chunk($delete, EdgeStateValues::CHUNK) as $chunk) {
            $this->table($this->entries)->where('name', $name)->whereIn('cidr', $chunk)->delete();
        }

        foreach (array_chunk($insert, EdgeStateValues::CHUNK) as $chunk) {
            $this->table($this->entries)->insert(array_map(static fn (string $cidr): array => ['name' => $name, 'cidr' => $cidr], $chunk));
        }
    }

    private function connection(): ConnectionInterface
    {
        return $this->db->connection($this->connection);
    }

    private function table(string $table): Builder
    {
        return $this->connection()->table($table);
    }
}
