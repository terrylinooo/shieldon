<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;

/**
 * The "database" section of config/shieldon.php: the connection and the
 * table names the migrations and the Eloquent repositories share.
 *
 * Table names are checked against an identifier pattern, so a config value
 * can never inject SQL into a migration or a query.
 */
final readonly class DatabaseOptions
{
    public const TABLES = [
        'rules' => 'shieldon_rules',
        'logs' => 'shieldon_logs',
        'settings' => 'shieldon_settings',
        'files' => 'shieldon_files',
        'edge_syncs' => 'shieldon_edge_syncs',
        'edge_entries' => 'shieldon_edge_entries',
        'users' => 'shieldon_users',
        'audit' => 'shieldon_audit',
        'api_keys' => 'shieldon_api_keys',
        'approvals' => 'shieldon_approvals',
        'components' => 'shieldon_components',
    ];

    private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,62}\z/';

    /**
     * @param  array<string, string>  $tables
     */
    private function __construct(public ?string $connection, private array $tables) {}

    /**
     * @throws InvalidConfig when the connection is not a name or a table name is not an identifier.
     */
    public static function from(Config $config): self
    {
        $options = Options::from($config, 'database');
        $connection = $options->all()['connection'] ?? null;

        if ($connection !== null && ! is_string($connection)) {
            throw new InvalidConfig('shieldon.database.connection must be a connection name or null.');
        }

        $tables = [];
        $section = $options->section('tables');

        foreach (self::TABLES as $key => $default) {
            $name = $section->string($key, $default);

            if (preg_match(self::IDENTIFIER, $name) !== 1) {
                throw new InvalidConfig(sprintf(
                    'shieldon.database.tables.%s must be a table name of letters, digits and underscores, "%s" given.', $key, $name,
                ));
            }

            $tables[$key] = $name;
        }

        return new self($connection === '' ? null : $connection, $tables);
    }

    /**
     * @param  key-of<self::TABLES>  $key
     */
    public function table(string $key): string
    {
        return $this->tables[$key];
    }
}
