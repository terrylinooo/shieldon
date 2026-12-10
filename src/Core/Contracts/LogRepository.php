<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use DateTimeImmutable;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;

/**
 * The record of what the firewall did to whom (2.x action logs).
 *
 * Entries are written by queued listeners, never on the request path.
 */
interface LogRepository
{
    public function append(LogEntry $entry): void;

    /**
     * Entries matching the query, newest first, with their ids.
     *
     * @return list<LogEntry>
     */
    public function query(LogQuery $query): array;

    /**
     * The number of entries matching the query, ignoring its limit and offset.
     */
    public function count(LogQuery $query): int;

    /**
     * Delete every entry that occurred before $cutoff. Returns how many
     * were deleted.
     */
    public function prune(DateTimeImmutable $cutoff): int;
}
