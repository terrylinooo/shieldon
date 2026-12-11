<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use DateTimeImmutable;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Edge\EdgeSyncResult;

/**
 * An EdgeStateRepository that lives in the current PHP process. Meant
 * for tests and for a sync whose state nothing else reads.
 */
final class InMemoryEdgeStateRepository implements EdgeStateRepository
{
    /** @var array<string, EdgeSyncRecord> */
    private array $syncs = [];

    /** @var array<string, array<string, true>> CIDRs held, by provider name. */
    private array $held = [];

    public function record(EdgeSyncResult $result, DateTimeImmutable $at): void
    {
        $name = EdgeStateValues::assertName($result->name);

        if ($result->dryRun) {
            return;
        }

        $record = EdgeSyncRecord::fromResult($result, $at);
        // Read back as a store would: the exclusions sorted by key.
        $this->syncs[$name] = new EdgeSyncRecord(
            $record->name, $record->provider, $record->syncedAt, $record->added, $record->removed, $record->unchanged,
            $record->duplicates, EdgeStateValues::decodeExcluded(EdgeStateValues::encodeExcluded($record->excluded)),
            $record->overCap, $record->error, $record->held,
        );

        if ($result->held !== null) {
            $this->held[$name] = array_fill_keys($result->held, true);
        }
    }

    public function syncs(): array
    {
        $syncs = $this->syncs;
        ksort($syncs, SORT_STRING);

        return array_values($syncs);
    }

    public function holders(array $cidrs): array
    {
        $holders = [];

        foreach (array_unique($cidrs) as $cidr) {
            foreach ($this->held as $name => $held) {
                if (isset($held[$cidr])) {
                    $holders[$cidr][] = (string) $name;
                }
            }
        }

        return EdgeStateValues::sorted($holders);
    }

    public function entries(string $name, string $search = '', int $limit = 100, int $offset = 0): array
    {
        return array_slice($this->matching($name, $search), max(0, $offset), max(0, $limit));
    }

    public function countEntries(string $name, string $search = ''): int
    {
        return count($this->matching($name, $search));
    }

    /**
     * @return list<string>
     */
    private function matching(string $name, string $search): array
    {
        $search = EdgeStateValues::search($search);

        if ($search === null) {
            return [];
        }

        $cidrs = array_values(array_filter(
            array_map('strval', array_keys($this->held[$name] ?? [])),
            static fn (string $cidr): bool => $search === '' || str_contains($cidr, $search),
        ));
        sort($cidrs, SORT_STRING);

        return $cidrs;
    }

    public function keepOnly(array $names): void
    {
        $keep = array_fill_keys($names, true);
        $this->syncs = array_intersect_key($this->syncs, $keep);
        $this->held = array_intersect_key($this->held, $keep);
    }
}
