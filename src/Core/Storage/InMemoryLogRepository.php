<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use DateTimeImmutable;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;

/**
 * A LogRepository that lives in the current PHP process. Meant for tests.
 */
final class InMemoryLogRepository implements LogRepository
{
    /**
     * @var array<int, LogEntry> Entries by id, oldest first.
     */
    private array $entries = [];

    private int $nextId = 1;

    public function append(LogEntry $entry): void
    {
        $id = $this->nextId++;
        $this->entries[$id] = $entry->withId($id);
    }

    public function query(LogQuery $query): array
    {
        $matches = $this->matching($query);

        usort($matches, static fn (LogEntry $a, LogEntry $b): int => [$b->occurredAt, $b->id] <=> [$a->occurredAt, $a->id]);

        return array_slice($matches, $query->offset, $query->limit);
    }

    public function count(LogQuery $query): int
    {
        return count($this->matching($query));
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        $before = count($this->entries);
        $this->entries = array_filter(
            $this->entries,
            static fn (LogEntry $entry): bool => $entry->occurredAt->getTimestamp() >= $cutoff->getTimestamp(),
        );

        return $before - count($this->entries);
    }

    /**
     * @return list<LogEntry>
     */
    private function matching(LogQuery $query): array
    {
        return array_values(array_filter($this->entries, $query->matches(...)));
    }
}
