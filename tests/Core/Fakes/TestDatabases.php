<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use PDO;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoSchema;

/**
 * Connections for the PDO contract tests: SQLite in memory always, MySQL
 * and PostgreSQL when SHIELDON_TEST_{MYSQL,PGSQL}_{DSN,USER,PASSWORD} are
 * set (the Docker matrix sets them).
 *
 * Each connection gets fresh tables under a random prefix, so parallel
 * runs can share one database server.
 */
final class TestDatabases
{
    public const DIALECTS = ['sqlite', 'mysql', 'pgsql'];

    /**
     * A PDO connection, or null when the dialect is not configured.
     */
    public static function pdo(string $dialect): ?PDO
    {
        if ($dialect === 'sqlite') {
            return new PDO('sqlite::memory:');
        }

        $env = 'SHIELDON_TEST_'.strtoupper($dialect);
        $dsn = getenv($env.'_DSN');

        if (! is_string($dsn) || $dsn === '') {
            return null;
        }

        return new PDO($dsn, (string) getenv($env.'_USER'), (string) getenv($env.'_PASSWORD'));
    }

    /**
     * A Database with freshly created tables, or null when the dialect is not configured.
     */
    public static function create(string $dialect): ?Database
    {
        $pdo = self::pdo($dialect);

        if ($pdo === null) {
            return null;
        }

        $db = new Database($pdo, self::prefix());
        (new PdoSchema($db))->create();

        return $db;
    }

    public static function prefix(): string
    {
        return 't'.bin2hex(random_bytes(4)).'_';
    }

    public static function skipReason(string $dialect): string
    {
        return sprintf('Set SHIELDON_TEST_%s_DSN to run the %s tests.', strtoupper($dialect), $dialect);
    }
}
