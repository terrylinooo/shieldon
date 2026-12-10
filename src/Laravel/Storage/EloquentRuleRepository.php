<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;
use Shieldon\Core\Storage\Paging;
use Shieldon\Laravel\Storage\Models\RuleRecord;

/**
 * A RuleRepository on a Laravel database connection, through Eloquent.
 * Returns Core Rule objects; the model never leaves this class.
 */
final readonly class EloquentRuleRepository implements RuleRepository
{
    public function __construct(
        private Clock $clock,
        private ?string $connection = null,
        private string $table = 'shieldon_rules',
    ) {}

    public function find(string $ip): ?Rule
    {
        $record = $this->active()->whereKey($ip)->first();

        return $record === null ? null : self::rule($record);
    }

    public function save(Rule $rule): void
    {
        $this->records()->upsert([[
            'ip' => $rule->ip,
            'type' => $rule->type->value,
            'reason' => $rule->reason->value,
            'created_at' => $rule->createdAt->getTimestamp(),
            'expires_at' => $rule->expiresAt?->getTimestamp(),
            'attempts' => $rule->attempts,
            'last_attempt_at' => $rule->lastAttemptAt?->getTimestamp(),
        ]], ['ip'], ['type', 'reason', 'created_at', 'expires_at', 'attempts', 'last_attempt_at']);
    }

    public function delete(string $ip): bool
    {
        return $this->records()->whereKey($ip)->delete() > 0;
    }

    public function recordAttempt(string $ip, int $within, int $resetAfter): int
    {
        $now = $this->now();
        $records = $this->records();
        $connection = $records->getConnection();
        $table = $records->getQuery()->getGrammar()->wrapTable($this->table);

        return (int) $connection->transaction(function () use ($connection, $table, $ip, $within, $resetAfter, $now): mixed {
            // One statement decides from the stored values, so concurrent
            // attempts each count; the query builder cannot bind values
            // inside a SET expression, hence plain SQL. Attempts comes
            // first: MySQL evaluates SET left to right.
            $connection->update(
                "UPDATE {$table} SET
                    attempts = CASE
                        WHEN ? - COALESCE(last_attempt_at, created_at) <= ? THEN attempts + 1
                        WHEN ? - COALESCE(last_attempt_at, created_at) > ? THEN 0
                        ELSE attempts
                    END,
                    last_attempt_at = ?
                WHERE ip = ? AND (expires_at IS NULL OR expires_at > ?)",
                [$now, $within, $now, $resetAfter, $now, $ip, $now],
            );

            // The update holds the row lock until commit, so this reads its result.
            return $this->active()->whereKey($ip)->value('attempts');
        });
    }

    public function list(?RuleType $type = null, int $limit = 50, int $offset = 0): array
    {
        Paging::assert($limit, $offset);

        return array_values($this->filtered($type)
            ->orderByDesc('created_at')
            ->orderBy('ip')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(self::rule(...))
            ->all());
    }

    public function count(?RuleType $type = null): int
    {
        return $this->filtered($type)->count();
    }

    public function prune(DateTimeImmutable $now): int
    {
        return $this->records()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now->getTimestamp())
            ->delete();
    }

    /**
     * @return Builder<RuleRecord>
     */
    private function filtered(?RuleType $type): Builder
    {
        return $this->active()->when($type !== null, fn (Builder $query) => $query->where('type', $type?->value));
    }

    /**
     * @return Builder<RuleRecord>
     */
    private function active(): Builder
    {
        $now = $this->now();

        return $this->records()->where(
            fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now),
        );
    }

    /**
     * @return Builder<RuleRecord>
     */
    private function records(): Builder
    {
        $model = new RuleRecord;
        $model->setConnection($this->connection);
        $model->setTable($this->table);

        return $model->newQuery();
    }

    private static function rule(RuleRecord $record): Rule
    {
        return new Rule(
            $record->ip,
            RuleType::from($record->type),
            Reason::from($record->reason),
            Timestamp::at($record->created_at),
            Timestamp::nullable($record->expires_at),
            $record->attempts,
            Timestamp::nullable($record->last_attempt_at),
        );
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
