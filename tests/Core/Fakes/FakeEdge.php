<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Closure;
use RuntimeException;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSet;
use Throwable;

/**
 * An edge firewall in memory, for EdgeSync: keeps its entries, counts
 * the batches, and can fail on a given apply() call or on read().
 */
final class FakeEdge implements EdgeBlocklist
{
    /** @var array<string, EdgeEntry> */
    public array $entries = [];

    /** @var list<array{add: list<string>, remove: list<string>, duplicates?: list<string>}> */
    public array $batches = [];

    /** @var list<string> Ids of items held twice, as read() reports them. */
    public array $duplicates = [];

    public ?int $failOnApply = null;

    public ?Throwable $failOnRead = null;

    /**
     * @param  (Closure(EdgeEntry): ?EdgeEntry)|null  $normalize
     */
    public function __construct(private int $batchSize = 100, private ?Closure $normalize = null) {}

    /**
     * @param  list<string>  $ranges
     */
    public function seed(array $ranges): void
    {
        foreach ($ranges as $range) {
            $entry = new EdgeEntry($range);
            $this->entries[$entry->cidr] = $entry;
        }
    }

    /**
     * @return list<string>
     */
    public function cidrs(): array
    {
        return array_keys($this->entries);
    }

    public function provider(): string
    {
        return 'Fake';
    }

    public function batchSize(): int
    {
        return $this->batchSize;
    }

    public function normalize(EdgeEntry $entry): ?EdgeEntry
    {
        return $this->normalize === null ? $entry : ($this->normalize)($entry);
    }

    public function read(): EdgeSet
    {
        if ($this->failOnRead !== null) {
            throw $this->failOnRead;
        }

        return new EdgeSet($this->entries, [], ['list' => 'v1'], $this->duplicates);
    }

    public function apply(EdgeSet $current, array $add, array $remove): EdgeSet
    {
        if ($this->failOnApply === count($this->batches) + 1) {
            throw new RuntimeException('apply failed');
        }

        $batch = [
            'add' => array_map(static fn (EdgeEntry $entry): string => $entry->cidr, $add),
            'remove' => array_map(static fn (EdgeEntry $entry): string => $entry->cidr, $remove),
        ];

        if ($current->duplicates() !== []) {
            $batch['duplicates'] = $current->duplicates();
            $this->duplicates = array_values(array_diff($this->duplicates, $current->duplicates()));
        }

        $this->batches[] = $batch;

        foreach ($remove as $entry) {
            unset($this->entries[$entry->cidr]);
        }

        foreach ($add as $entry) {
            $this->entries[$entry->cidr] = $entry;
        }

        return $current->with($add, $remove);
    }
}
