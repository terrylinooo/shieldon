<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

/**
 * Laravel connections for the Eloquent contract tests: the in-memory
 * SQLite test connection always, MySQL and PostgreSQL from the same
 * SHIELDON_TEST_* variables as the PDO tests.
 */
final class TestConnections
{
    public const NAMES = ['testing', 'mysql', 'pgsql'];

    /**
     * The connection config, or null when the connection is not configured.
     * "testing" is configured by the TestCase.
     *
     * @return array<string, string>|null
     */
    public static function config(string $name): ?array
    {
        $env = 'SHIELDON_TEST_'.strtoupper($name);
        $dsn = getenv($env.'_DSN');

        if (! is_string($dsn) || ! str_contains($dsn, ':')) {
            return null;
        }

        [$driver, $parameters] = explode(':', $dsn, 2);
        parse_str(str_replace(';', '&', $parameters), $options);

        $config = [
            'driver' => $driver,
            'host' => is_string($options['host'] ?? null) ? $options['host'] : '127.0.0.1',
            'port' => is_string($options['port'] ?? null) ? $options['port'] : ($driver === 'pgsql' ? '5432' : '3306'),
            'database' => is_string($options['dbname'] ?? null) ? $options['dbname'] : '',
            'username' => (string) getenv($env.'_USER'),
            'password' => (string) getenv($env.'_PASSWORD'),
            'charset' => 'utf8',
            'prefix' => '',
        ];

        return $driver === 'mysql'
            ? ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'] + $config
            : $config;
    }
}
