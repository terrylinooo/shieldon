<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Laravel\Storage\Models\LogRecord;

/**
 * A LogRepository on a Laravel database connection, through Eloquent.
 * Returns Core LogEntry objects; the model never leaves this class.
 */
final readonly class EloquentLogRepository implements LogRepository
{
    public function __construct(
        private ?string $connection = null,
        private string $table = 'shieldon_logs',
    ) {}

    public function append(LogEntry $entry): void
    {
        $this->records()->insert([
            'ip' => $entry->ip,
            'action' => $entry->action->value,
            'reason' => $entry->reason?->value,
            'detail' => $entry->detail,
            'method' => $entry->method,
            'path' => $entry->path,
            'user_agent' => $entry->userAgent,
            'occurred_at' => $entry->occurredAt->getTimestamp(),
        ]);
    }

    public function query(LogQuery $query): array
    {
        return array_values($this->filtered($query)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->offset($query->offset)
            ->limit($query->limit)
            ->get()
            ->map(self::entry(...))
            ->all());
    }

    public function count(LogQuery $query): int
    {
        return $this->filtered($query)->count();
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        return $this->records()->where('occurred_at', '<', $cutoff->getTimestamp())->delete();
    }

    /**
     * @return Builder<LogRecord>
     */
    private function filtered(LogQuery $query): Builder
    {
        return $this->records()
            ->when($query->ip !== null, fn (Builder $q) => $q->where('ip', $query->ip))
            ->when($query->action !== null, fn (Builder $q) => $q->where('action', $query->action?->value))
            ->when($query->reason !== null, fn (Builder $q) => $q->where('reason', $query->reason?->value))
            ->when($query->since !== null, fn (Builder $q) => $q->where('occurred_at', '>=', $query->since?->getTimestamp()))
            ->when($query->until !== null, fn (Builder $q) => $q->where('occurred_at', '<', $query->until?->getTimestamp()));
    }

    /**
     * @return Builder<LogRecord>
     */
    private function records(): Builder
    {
        $model = new LogRecord;
        $model->setConnection($this->connection);
        $model->setTable($this->table);

        return $model->newQuery();
    }

    private static function entry(LogRecord $record): LogEntry
    {
        return new LogEntry(
            $record->ip,
            Action::from($record->action),
            $record->reason === null ? null : Reason::from($record->reason),
            Timestamp::at($record->occurred_at),
            $record->detail,
            $record->method,
            $record->path,
            $record->user_agent,
            $record->id,
        );
    }
}
