<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\Paging;
use Shieldon\Core\Storage\Pdo\RuleSql;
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

    public function delete(string $ip, RuleType ...$types): bool
    {
        return $this->records()
            ->whereKey($ip)
            ->when($types !== [], fn (Builder $query) => $query->whereIn('type', array_map(static fn (RuleType $type): string => $type->value, $types)))
            ->delete() > 0;
    }

    public function recordAttempt(string $ip, int $within, int $resetAfter): int
    {
        $now = $this->now();
        $records = $this->records();
        $connection = $records->getModel()->getConnection();
        // The query builder cannot bind values inside a SET expression,
        // hence plain SQL, shared with PdoRuleRepository. wrapTable() adds
        // the connection's table prefix.
        $update = RuleSql::recordAttempt($records->getQuery()->getGrammar()->wrapTable($this->table));
        $params = RuleSql::recordAttemptParams($ip, $now, $within, $resetAfter);

        if ($connection->getDriverName() === 'pgsql') {
            // scalar() runs on the read PDO by default, a replica on a
            // connection with read and write hosts: this is a write, so it
            // goes to the write PDO, and counts as one for "sticky".
            $attempts = (int) $connection->scalar($update.' RETURNING attempts', $params, false);
            $connection->recordsHaveBeenModified();

            return $attempts;
        }

        return (int) $connection->transaction(function () use ($connection, $update, $params, $ip, $now): mixed {
            $connection->update($update, $params);

            // The update holds the row lock until commit, so this reads its
            // result, judged at the same $now as the update.
            return $this->active($now)->whereKey($ip)->value('attempts');
        });
    }

    public function escalate(string $ip): bool
    {
        $records = $this->records();
        $table = $records->getQuery()->getGrammar()->wrapTable($this->table);

        return $records->getModel()->getConnection()->update(
            RuleSql::escalate($table),
            RuleSql::escalateParams($ip, $this->now()),
        ) > 0;
    }

    public function lift(string $ip): bool
    {
        return $this->active()->whereKey($ip)->where('type', RuleType::TemporaryDeny->value)->delete() > 0;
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

    public function edgeBans(bool $manual, int $limit, ?Rule $after = null): array
    {
        Paging::assert($limit, 0);

        $query = $this->filtered(RuleType::Deny);

        if ($manual) {
            $query->where('reason', Reason::ManualBan->value);
        } else {
            $query->where('reason', '!=', Reason::ManualBan->value)->whereNull('expires_at');
        }

        if ($after !== null) {
            $at = $after->createdAt->getTimestamp();
            $query->where(fn (Builder $query) => $query->where('created_at', '<', $at)
                ->orWhere(fn (Builder $query) => $query->where('created_at', $at)->where('ip', '>', $after->ip)));
        }

        return array_values($query->orderByDesc('created_at')->orderBy('ip')->limit($limit)->get()->map(self::rule(...))->all());
    }

    public function countEdgeBans(): int
    {
        return $this->filtered(RuleType::Deny)
            ->where(fn (Builder $query) => $query->where('reason', Reason::ManualBan->value)->orWhereNull('expires_at'))
            ->count();
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        return $this->records()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $cutoff->getTimestamp())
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
    private function active(?int $now = null): Builder
    {
        $now ??= $this->now();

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
