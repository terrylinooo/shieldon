<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use InvalidArgumentException;
use PDO;

/**
 * The SQL databases the PDO stores support, and the syntax that differs
 * between them.
 */
enum Dialect: string
{
    case MySql = 'mysql';
    case PostgreSql = 'pgsql';
    case Sqlite = 'sqlite';

    /**
     * @throws InvalidArgumentException when the PDO driver is not supported.
     */
    public static function of(PDO $pdo): self
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return self::tryFrom(is_string($driver) ? $driver : '')
            ?? throw new InvalidArgumentException(sprintf(
                'The "%s" PDO driver is not supported; use mysql, pgsql or sqlite.', is_string($driver) ? $driver : '?',
            ));
    }

    /**
     * Quote an identifier. Callers pass only identifiers they validated, so
     * this is about reserved words, not about escaping input.
     */
    public function quote(string $identifier): string
    {
        return $this === self::MySql ? '`'.$identifier.'`' : '"'.$identifier.'"';
    }

    /**
     * An upsert: insert $columns, or on a conflict on $keys set $update to
     * the values that were to be inserted.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $keys
     * @param  list<string>  $update
     */
    public function upsert(string $table, array $columns, array $keys, array $update): string
    {
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table, implode(', ', $columns), implode(', ', array_fill(0, count($columns), '?')),
        );

        if ($this === self::MySql) {
            // VALUES(col) is deprecated since MySQL 8.0.20 but still works,
            // and MariaDB and MySQL 5.7 have no row alias (INSERT ... AS new).
            // Switch to the alias once those are no longer supported.
            return $sql.' ON DUPLICATE KEY UPDATE '.implode(', ', array_map(
                static fn (string $column): string => sprintf('%1$s = VALUES(%1$s)', $column), $update,
            ));
        }

        return $sql.sprintf(' ON CONFLICT (%s) DO UPDATE SET ', implode(', ', $keys)).implode(', ', array_map(
            static fn (string $column): string => sprintf('%1$s = excluded.%1$s', $column), $update,
        ));
    }
}
