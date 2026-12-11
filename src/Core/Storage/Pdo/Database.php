<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use Shieldon\Core\Enums\Dialect;
use Throwable;

/**
 * A PDO connection with the table prefix the PDO stores share.
 *
 * Table names are a fixed set joined to a validated prefix, and every value
 * goes through a bound parameter, so nothing from a request ever becomes
 * SQL. The connection must throw on errors (PDO::ERRMODE_EXCEPTION, the
 * default since PHP 8).
 *
 * Tested on MySQL 8.0, PostgreSQL 17 and the SQLite bundled with PHP. The
 * SQL is meant to run on MySQL 5.7+, MariaDB 10.3+, PostgreSQL 10+ and
 * SQLite 3.24+ (the first versions with the upserts it uses), but those
 * older servers and MariaDB are not part of the test suite.
 */
final readonly class Database
{
    /**
     * The tables of the PDO stores, created by PdoSchema.
     */
    public const TABLES = ['rules', 'logs', 'settings', 'counters', 'pool_members', 'edge_syncs', 'edge_entries'];

    private const PREFIX = '/^([A-Za-z_][A-Za-z0-9_]{0,31})?\z/';

    public Dialect $dialect;

    /**
     * @throws InvalidArgumentException when the prefix is not an identifier,
     *                                  the driver is not supported or errors do not throw.
     */
    public function __construct(public PDO $pdo, public string $prefix = 'shieldon_')
    {
        if (preg_match(self::PREFIX, $prefix) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The table prefix must be empty or up to 32 letters, digits and underscores not starting with a digit, "%s" given.', $prefix,
            ));
        }

        if ($pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('The PDO connection must use PDO::ERRMODE_EXCEPTION.');
        }

        $this->dialect = Dialect::of($pdo);
    }

    /**
     * The quoted, prefixed name of one of TABLES.
     *
     * @throws InvalidArgumentException for any other name.
     */
    public function table(string $name): string
    {
        return $this->dialect->quote($this->name($name));
    }

    /**
     * The prefixed name of one of TABLES, or of an index on one, unquoted.
     *
     * @throws InvalidArgumentException when $table is not one of TABLES.
     */
    public function name(string $table, string $suffix = ''): string
    {
        if (! in_array($table, self::TABLES, true)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a Shieldon table.', $table));
        }

        return $this->prefix.$table.$suffix;
    }

    /**
     * @param  list<scalar|null>  $params
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->setFetchMode(PDO::FETCH_ASSOC);

        // Bind with types: SQLite compares an integer to a text parameter
        // as text, so "gap <= '5'" would always be true.
        foreach ($params as $i => $value) {
            $statement->bindValue($i + 1, $value, match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }

        $statement->execute();

        return $statement;
    }

    /**
     * The first column of the first row, or null when there is no row.
     *
     * @param  list<scalar|null>  $params
     */
    public function value(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * Run $callback in a transaction, or in the caller's when one is open.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function atomically(callable $callback): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $callback();
        }

        $this->pdo->beginTransaction();

        try {
            $result = $callback();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }
}
