<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use DateTimeImmutable;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Dialect;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\Paging;

/**
 * A RuleRepository in a SQL database. find() is one primary key lookup.
 */
final readonly class PdoRuleRepository implements RuleRepository
{
    private const COLUMNS = ['ip', 'type', 'reason', 'created_at', 'expires_at', 'attempts', 'last_attempt_at'];

    public function __construct(
        private Database $db,
        private Clock $clock = new SystemClock,
    ) {}

    public function find(string $ip): ?Rule
    {
        $row = $this->db->run(
            sprintf('SELECT %s FROM %s WHERE ip = ? AND %s', implode(', ', self::COLUMNS), $this->table(), RuleSql::ACTIVE),
            [$ip, $this->now()],
        )->fetch();

        return is_array($row) ? self::rule($row) : null;
    }

    public function save(Rule $rule): void
    {
        $this->db->run(
            $this->db->dialect->upsert($this->table(), self::COLUMNS, ['ip'], array_slice(self::COLUMNS, 1)),
            [
                $rule->ip,
                $rule->type->value,
                $rule->reason->value,
                $rule->createdAt->getTimestamp(),
                $rule->expiresAt?->getTimestamp(),
                $rule->attempts,
                $rule->lastAttemptAt?->getTimestamp(),
            ],
        );
    }

    public function delete(string $ip, RuleType ...$types): bool
    {
        $sql = "DELETE FROM {$this->table()} WHERE ip = ?";
        $params = [$ip];

        if ($types !== []) {
            $sql .= sprintf(' AND type IN (%s)', implode(', ', array_fill(0, count($types), '?')));
            $params = [$ip, ...array_values(array_map(static fn (RuleType $type): string => $type->value, $types))];
        }

        return $this->db->run($sql, $params)->rowCount() > 0;
    }

    public function recordAttempt(string $ip, int $within, int $resetAfter): int
    {
        $now = $this->now();
        $update = RuleSql::recordAttempt($this->table());
        $params = RuleSql::recordAttemptParams($ip, $now, $within, $resetAfter);

        if ($this->db->dialect === Dialect::PostgreSql) {
            return (int) $this->db->value($update.' RETURNING attempts', $params);
        }

        return (int) $this->db->atomically(function () use ($update, $params, $ip, $now): mixed {
            $this->db->run($update, $params);

            // The update holds the row lock until commit, so this reads its result.
            return $this->db->value(
                sprintf('SELECT attempts FROM %s WHERE ip = ? AND %s', $this->table(), RuleSql::ACTIVE),
                [$ip, $now],
            );
        });
    }

    public function escalate(string $ip): bool
    {
        return $this->db->run(RuleSql::escalate($this->table()), RuleSql::escalateParams($ip, $this->now()))->rowCount() > 0;
    }

    public function lift(string $ip): bool
    {
        return $this->db->run(
            sprintf('DELETE FROM %s WHERE ip = ? AND type = ? AND %s', $this->table(), RuleSql::ACTIVE),
            [$ip, RuleType::TemporaryDeny->value, $this->now()],
        )->rowCount() > 0;
    }

    public function list(?RuleType $type = null, int $limit = 50, int $offset = 0): array
    {
        Paging::assert($limit, $offset);
        [$where, $params] = $this->filter($type);

        $rows = $this->db->run(sprintf(
            'SELECT %s FROM %s WHERE %s ORDER BY created_at DESC, ip ASC LIMIT %d OFFSET %d',
            implode(', ', self::COLUMNS), $this->table(), $where, $limit, $offset,
        ), $params)->fetchAll();

        return array_values(array_map(self::rule(...), array_filter($rows, is_array(...))));
    }

    public function count(?RuleType $type = null): int
    {
        [$where, $params] = $this->filter($type);

        return (int) $this->db->value("SELECT COUNT(*) FROM {$this->table()} WHERE {$where}", $params);
    }

    public function edgeBans(bool $manual, int $limit, ?Rule $after = null): array
    {
        Paging::assert($limit, 0);
        [$where, $params] = $this->filter(RuleType::Deny);
        $where .= $manual ? ' AND reason = ?' : ' AND reason <> ? AND expires_at IS NULL';
        $params[] = Reason::ManualBan->value;

        if ($after !== null) {
            $where .= ' AND (created_at < ? OR (created_at = ? AND ip > ?))';
            $at = $after->createdAt->getTimestamp();
            array_push($params, $at, $at, $after->ip);
        }

        $rows = $this->db->run(sprintf(
            'SELECT %s FROM %s WHERE %s ORDER BY created_at DESC, ip ASC LIMIT %d',
            implode(', ', self::COLUMNS), $this->table(), $where, $limit,
        ), $params)->fetchAll();

        return array_values(array_map(self::rule(...), array_filter($rows, is_array(...))));
    }

    public function countEdgeBans(): int
    {
        [$where, $params] = $this->filter(RuleType::Deny);
        $params[] = Reason::ManualBan->value;

        return (int) $this->db->value("SELECT COUNT(*) FROM {$this->table()} WHERE {$where} AND (reason = ? OR expires_at IS NULL)", $params);
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        return $this->db->run(
            "DELETE FROM {$this->table()} WHERE expires_at IS NOT NULL AND expires_at <= ?",
            [$cutoff->getTimestamp()],
        )->rowCount();
    }

    /**
     * @return array{string, list<int|string>}
     */
    private function filter(?RuleType $type): array
    {
        return $type === null
            ? [RuleSql::ACTIVE, [$this->now()]]
            : [RuleSql::ACTIVE.' AND type = ?', [$this->now(), $type->value]];
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function rule(array $row): Rule
    {
        return new Rule(
            self::string($row['ip']),
            RuleType::from(self::string($row['type'])),
            Reason::from(self::string($row['reason'])),
            Timestamp::at(self::int($row['created_at'])),
            Timestamp::nullable(self::nullableInt($row['expires_at'])),
            self::int($row['attempts']),
            Timestamp::nullable(self::nullableInt($row['last_attempt_at'])),
        );
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : self::int($value);
    }

    private function table(): string
    {
        return $this->db->table('rules');
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
