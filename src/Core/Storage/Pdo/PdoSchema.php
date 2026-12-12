<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use Shieldon\Core\Enums\Dialect;

/**
 * Creates and drops the tables of the PDO stores.
 *
 * Laravel applications use the package migrations instead. Every statement
 * is idempotent, so create() can run on each deploy.
 *
 * Times are Unix timestamps in BIGINT columns, so no database time zone is
 * involved. Text that is compared or sorted (IP addresses, keys) uses a
 * binary collation, so every database orders it the same way.
 */
final readonly class PdoSchema
{
    public function __construct(private Database $db) {}

    /**
     * Create the tables and their indexes that do not exist yet: run it
     * again after an upgrade to add the indexes a new version brings to a
     * table there is.
     */
    public function create(): void
    {
        foreach ($this->statements() as $sql) {
            $this->db->pdo->exec($sql);
        }

        if ($this->db->dialect === Dialect::MySql) {
            $this->addMissingMySqlIndexes();
        }
    }

    public function drop(): void
    {
        foreach (array_reverse(Database::TABLES) as $table) {
            $this->db->pdo->exec('DROP TABLE IF EXISTS '.$this->db->table($table));
        }
    }

    /**
     * @return list<string>
     */
    public function statements(): array
    {
        $statements = [];

        foreach ($this->tables() as $table => [$columns, $indexes]) {
            $statements = [...$statements, ...$this->createTable($table, $columns, $indexes)];
        }

        return $statements;
    }

    /**
     * Columns and indexes of each table. Index entries are
     * [suffix, columns, unique].
     *
     * @return array<string, array{list<string>, list<array{string, list<string>, bool}>}>
     */
    private function tables(): array
    {
        $bigint = $this->db->dialect === Dialect::Sqlite ? 'INTEGER' : 'BIGINT';
        $key = fn (int $length): string => sprintf('VARCHAR(%d)%s', $length, $this->binary());
        $id = match ($this->db->dialect) {
            Dialect::MySql => 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
            Dialect::PostgreSql => 'id BIGSERIAL PRIMARY KEY',
            Dialect::Sqlite => 'id INTEGER PRIMARY KEY AUTOINCREMENT',
        };

        return [
            'rules' => [[
                'ip '.$key(45).' NOT NULL PRIMARY KEY',
                'type VARCHAR(16) NOT NULL',
                'reason VARCHAR(32) NOT NULL',
                "created_at {$bigint} NOT NULL",
                "expires_at {$bigint} NULL",
                'attempts INTEGER NOT NULL DEFAULT 0',
                "last_attempt_at {$bigint} NULL",
            ], [
                ['_type_created_at_index', ['type', 'created_at'], false],
                // RuleRepository::edgeBans(): the manual bans, and the bans for good.
                ['_type_reason_created_at_index', ['type', 'reason', 'created_at'], false],
                ['_type_expires_at_created_at_index', ['type', 'expires_at', 'created_at'], false],
                ['_created_at_index', ['created_at'], false],
                ['_expires_at_index', ['expires_at'], false],
            ]],
            'logs' => [[
                $id,
                'ip '.$key(45).' NOT NULL',
                'action VARCHAR(16) NOT NULL',
                'reason VARCHAR(32) NULL',
                'detail VARCHAR(255) NULL',
                'method VARCHAR(16) NOT NULL',
                'path VARCHAR(2048) NOT NULL',
                'user_agent VARCHAR(512) NOT NULL',
                "occurred_at {$bigint} NOT NULL",
            ], [
                ['_occurred_at_index', ['occurred_at'], false],
                ['_ip_occurred_at_index', ['ip', 'occurred_at'], false],
            ]],
            'settings' => [[
                'name '.$key(191).' NOT NULL PRIMARY KEY',
                'value TEXT NOT NULL',
            ], []],
            'counters' => [[
                'name '.$key(191).' NOT NULL PRIMARY KEY',
                "value {$bigint} NOT NULL",
                "expires_at {$bigint} NOT NULL",
            ], [
                ['_expires_at_index', ['expires_at'], false],
            ]],
            'pool_members' => [[
                $id,
                'pool '.$key(191).' NOT NULL',
                'member CHAR(64)'.$this->ascii().' NOT NULL',
                "seen_at {$bigint} NOT NULL",
                "expires_at {$bigint} NOT NULL",
            ], [
                ['_pool_member_unique', ['pool', 'member'], true],
                ['_pool_seen_at_index', ['pool', 'seen_at'], false],
                ['_expires_at_index', ['expires_at'], false],
            ]],
            'edge_syncs' => [[
                'name '.$key(64).' NOT NULL PRIMARY KEY',
                'provider VARCHAR(64) NOT NULL',
                "synced_at {$bigint} NOT NULL",
                'added INTEGER NOT NULL DEFAULT 0',
                'removed INTEGER NOT NULL DEFAULT 0',
                'unchanged INTEGER NOT NULL DEFAULT 0',
                'duplicates INTEGER NOT NULL DEFAULT 0',
                'over_cap INTEGER NOT NULL DEFAULT 0',
                'held INTEGER NULL',
                'excluded TEXT NOT NULL',
                'error TEXT NULL',
            ], []],
            'edge_entries' => [[
                $id,
                'name '.$key(64).' NOT NULL',
                'cidr '.$key(49).' NOT NULL',
            ], [
                ['_name_cidr_unique', ['name', 'cidr'], true],
                ['_cidr_index', ['cidr'], false],
            ]],
        ];
    }

    /**
     * MySQL has no CREATE INDEX IF NOT EXISTS, and its indexes go inline in
     * CREATE TABLE IF NOT EXISTS, which skips a table there is: add the
     * indexes such a table lacks.
     */
    private function addMissingMySqlIndexes(): void
    {
        foreach ($this->tables() as $table => [, $indexes]) {
            foreach ($indexes as [$suffix, $on, $unique]) {
                $index = $this->db->name($table, $suffix);
                $exists = $this->db->value(
                    'SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                    [$this->db->name($table), $index],
                );

                if ((int) $exists === 0) {
                    $this->db->pdo->exec(sprintf(
                        'CREATE %sINDEX %s ON %s (%s)',
                        $unique ? 'UNIQUE ' : '', $this->db->dialect->quote($index), $this->db->table($table), implode(', ', $on),
                    ));
                }
            }
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  list<array{string, list<string>, bool}>  $indexes
     * @return list<string>
     */
    private function createTable(string $table, array $columns, array $indexes): array
    {
        $name = $this->db->table($table);

        // MySQL has no CREATE INDEX IF NOT EXISTS, so its indexes go inline.
        if ($this->db->dialect === Dialect::MySql) {
            foreach ($indexes as [$suffix, $on, $unique]) {
                $columns[] = sprintf(
                    '%s %s (%s)',
                    $unique ? 'UNIQUE KEY' : 'KEY', $this->db->dialect->quote($this->db->name($table, $suffix)), implode(', ', $on),
                );
            }

            return [sprintf(
                "CREATE TABLE IF NOT EXISTS %s (\n    %s\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin",
                $name, implode(",\n    ", $columns),
            )];
        }

        $statements = [sprintf("CREATE TABLE IF NOT EXISTS %s (\n    %s\n)", $name, implode(",\n    ", $columns))];

        foreach ($indexes as [$suffix, $on, $unique]) {
            $statements[] = sprintf(
                'CREATE %sINDEX IF NOT EXISTS %s ON %s (%s)',
                $unique ? 'UNIQUE ' : '', $this->db->dialect->quote($this->db->name($table, $suffix)), $name, implode(', ', $on),
            );
        }

        return $statements;
    }

    /**
     * Pool members are hex SHA-256 hashes. On MySQL, utf8mb4 would reserve
     * four bytes per character, so the column is ASCII: the unique index on
     * (pool, member) stays small and within the index length limit of older
     * row formats.
     */
    private function ascii(): string
    {
        return $this->db->dialect === Dialect::MySql ? ' CHARACTER SET ascii COLLATE ascii_bin' : '';
    }

    /**
     * A collation that compares and sorts bytes. MySQL tables get one as
     * their default; SQLite compares bytes already.
     */
    private function binary(): string
    {
        return $this->db->dialect === Dialect::PostgreSql ? ' COLLATE "C"' : '';
    }
}
