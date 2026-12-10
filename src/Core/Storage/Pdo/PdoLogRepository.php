<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use DateTimeImmutable;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;

/**
 * A LogRepository in a SQL database.
 */
final readonly class PdoLogRepository implements LogRepository
{
    private const COLUMNS = ['ip', 'action', 'reason', 'detail', 'method', 'path', 'user_agent', 'occurred_at'];

    public function __construct(private Database $db) {}

    public function append(LogEntry $entry): void
    {
        $this->db->run(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                $this->table(), implode(', ', self::COLUMNS), implode(', ', array_fill(0, count(self::COLUMNS), '?')),
            ),
            [
                $entry->ip,
                $entry->action->value,
                $entry->reason?->value,
                $entry->detail,
                $entry->method,
                $entry->path,
                $entry->userAgent,
                $entry->occurredAt->getTimestamp(),
            ],
        );
    }

    public function query(LogQuery $query): array
    {
        [$where, $params] = self::filter($query);

        $rows = $this->db->run(sprintf(
            'SELECT id, %s FROM %s WHERE %s ORDER BY occurred_at DESC, id DESC LIMIT %d OFFSET %d',
            implode(', ', self::COLUMNS), $this->table(), $where, $query->limit, $query->offset,
        ), $params)->fetchAll();

        return array_values(array_map(self::entry(...), array_filter($rows, is_array(...))));
    }

    public function count(LogQuery $query): int
    {
        [$where, $params] = self::filter($query);

        return (int) $this->db->value("SELECT COUNT(*) FROM {$this->table()} WHERE {$where}", $params);
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        return $this->db->run(
            "DELETE FROM {$this->table()} WHERE occurred_at < ?",
            [$cutoff->getTimestamp()],
        )->rowCount();
    }

    /**
     * @return array{string, list<int|string>}
     */
    private static function filter(LogQuery $query): array
    {
        $conditions = ['1 = 1'];
        $params = [];

        foreach ([
            'ip = ?' => $query->ip,
            'action = ?' => $query->action?->value,
            'reason = ?' => $query->reason?->value,
            'occurred_at >= ?' => $query->since?->getTimestamp(),
            'occurred_at < ?' => $query->until?->getTimestamp(),
        ] as $condition => $value) {
            if ($value !== null) {
                $conditions[] = $condition;
                $params[] = $value;
            }
        }

        return [implode(' AND ', $conditions), $params];
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function entry(array $row): LogEntry
    {
        $text = static fn (string $column): string => is_scalar($row[$column]) ? (string) $row[$column] : '';

        return new LogEntry(
            $text('ip'),
            Action::from($text('action')),
            $row['reason'] === null ? null : Reason::from($text('reason')),
            Timestamp::at((int) $text('occurred_at')),
            $row['detail'] === null ? null : $text('detail'),
            $text('method'),
            $text('path'),
            $text('user_agent'),
            (int) $text('id'),
        );
    }

    private function table(): string
    {
        return $this->db->table('logs');
    }
}
