<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use InvalidArgumentException;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\Dialect;

/**
 * A CounterStore in a SQL database, shared by every PHP process that uses
 * the same database.
 *
 * increment() is one atomic upsert: PostgreSQL returns the new value with
 * RETURNING, MySQL through LAST_INSERT_ID(expr) on the same connection,
 * SQLite reads it back in the upsert's transaction. touch() is three short
 * statements; none of them scans more than the pool it touches.
 *
 * On MySQL, increment() leaves its value as the connection's
 * LAST_INSERT_ID(). Give the store a connection of its own, or read
 * lastInsertId() right after your own insert, when application code shares
 * the PDO.
 *
 * Members are stored as SHA-256 hashes, so session ids never reach the
 * database. Keys and pool names longer than a column are hashed too.
 * Expired rows are skipped when read and deleted by prune(), which belongs
 * in a scheduled job, not on the request path.
 */
final readonly class PdoCounterStore implements CounterStore
{
    private const MAX_NAME = 191;

    public function __construct(
        private Database $db,
        private Clock $clock = new SystemClock,
    ) {}

    public function increment(string $key, int $ttl): int
    {
        $this->assertTtl($ttl);
        $now = $this->now();
        $table = $this->db->table('counters');
        $params = [self::name($key), $now + $ttl, $now, $now];

        if ($this->db->dialect === Dialect::MySql) {
            // LAST_INSERT_ID(expr) hands the value to this connection's next
            // LAST_INSERT_ID() call, so the upsert and its result stay atomic.
            // VALUES(col): see Dialect::upsert().
            $this->db->run(
                "INSERT INTO {$table} (name, value, expires_at) VALUES (?, LAST_INSERT_ID(1), ?)
                ON DUPLICATE KEY UPDATE
                    value = LAST_INSERT_ID(IF(expires_at <= ?, 1, value + 1)),
                    expires_at = IF(expires_at <= ?, VALUES(expires_at), expires_at)",
                $params,
            );

            return (int) $this->db->value('SELECT LAST_INSERT_ID()');
        }

        // Unqualified columns in DO UPDATE are ambiguous, so qualify them.
        $upsert = "INSERT INTO {$table} (name, value, expires_at) VALUES (?, 1, ?)
            ON CONFLICT (name) DO UPDATE SET
                value = CASE WHEN {$table}.expires_at <= ? THEN 1 ELSE {$table}.value + 1 END,
                expires_at = CASE WHEN {$table}.expires_at <= ? THEN excluded.expires_at ELSE {$table}.expires_at END";

        if ($this->db->dialect === Dialect::PostgreSql) {
            return (int) $this->db->value($upsert.' RETURNING value', $params);
        }

        // SQLite before 3.35 has no RETURNING. The upsert takes the write
        // lock, so the read in the same transaction sees exactly its result.
        return (int) $this->db->atomically(function () use ($upsert, $params, $table): mixed {
            $this->db->run($upsert, $params);

            return $this->db->value("SELECT value FROM {$table} WHERE name = ?", [$params[0]]);
        });
    }

    public function get(string $key): int
    {
        return (int) $this->db->value(
            "SELECT value FROM {$this->db->table('counters')} WHERE name = ? AND expires_at > ?",
            [self::name($key), $this->now()],
        );
    }

    public function forget(string $key): void
    {
        $this->db->run("DELETE FROM {$this->db->table('counters')} WHERE name = ?", [self::name($key)]);
    }

    public function touch(string $pool, string $member, int $ttl): int
    {
        $this->assertTtl($ttl);
        $now = $this->now();
        $table = $this->db->table('pool_members');
        $pool = self::name($pool);
        $member = hash('sha256', $member);

        // Three statements, deliberately not one transaction: on MySQL two
        // members joining the same pool would take gap locks on the DELETE
        // and deadlock on the INSERT. Each statement is atomic, so the only
        // race is a position off by one while others join (see CounterStore).
        //
        // A member back after expiring joins at the end: drop its old row,
        // so the upsert below inserts a new one with a new id.
        $this->db->run(
            "DELETE FROM {$table} WHERE pool = ? AND member = ? AND seen_at < ?",
            [$pool, $member, $now - $ttl],
        );

        $this->db->run(
            $this->db->dialect->upsert($table, ['pool', 'member', 'seen_at', 'expires_at'], ['pool', 'member'], ['seen_at', 'expires_at']),
            [$pool, $member, $now, $now + $ttl],
        );

        // Ids grow with arrival, so the position is the number of members
        // still present that arrived no later than this one.
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM {$table} WHERE pool = ? AND seen_at >= ?
                AND id <= (SELECT id FROM {$table} WHERE pool = ? AND member = ?)",
            [$pool, $now - $ttl, $pool, $member],
        );
    }

    public function forgetPool(string $pool): void
    {
        $this->db->run("DELETE FROM {$this->db->table('pool_members')} WHERE pool = ?", [self::name($pool)]);
    }

    /**
     * Delete expired counters and pool members. Returns how many rows were
     * deleted. A pool member expires $ttl seconds after its last touch.
     */
    public function prune(): int
    {
        $now = $this->now();

        return $this->db->run("DELETE FROM {$this->db->table('counters')} WHERE expires_at <= ?", [$now])->rowCount()
            + $this->db->run("DELETE FROM {$this->db->table('pool_members')} WHERE expires_at < ?", [$now])->rowCount();
    }

    private static function name(string $name): string
    {
        return strlen($name) > self::MAX_NAME ? 'sha256:'.hash('sha256', $name) : $name;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function assertTtl(int $ttl): void
    {
        if ($ttl < 1) {
            throw new InvalidArgumentException(sprintf('The TTL must be at least one second, %d given.', $ttl));
        }
    }
}
