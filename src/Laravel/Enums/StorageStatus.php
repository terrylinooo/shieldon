<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Where a kind of data Shieldon keeps stands, as the System page shows
 * it under "Storage": whether every server and worker sees the same
 * data, from the driver of the store that holds it.
 */
enum StorageStatus: string
{
    /** In a store every server shares: redis, memcached, dynamodb, or database on a server database. */
    case Shared = 'shared';

    /**
     * In a store of one server: file, apc, octane, or an sqlite file
     * (through the database cache driver or as the database itself).
     * Fine on a single server.
     */
    case SingleServer = 'single_server';

    /** In a store forgotten after each request (array, null): counters never trip. */
    case PerRequest = 'per_request';

    /** Not cached at all (array, null): the settings table is read on every request. */
    case Uncached = 'uncached';

    /** In the database, through the published migrations' tables. */
    case Database = 'database';

    /** In a store of the app's own binding, which Shieldon cannot judge. */
    case Custom = 'custom';

    /** A cache driver Shieldon does not know. */
    case Unknown = 'unknown';

    /** The store or the connection named is not defined. */
    case Undefined = 'undefined';

    /**
     * How a cache store holds counters, or caches the settings
     * ($counts false), from its driver (null when it is not defined).
     * For the database driver, $connection is the driver of the
     * database connection it uses: an sqlite file is one server's.
     */
    public static function ofCache(?string $driver, bool $counts, ?string $connection = null): self
    {
        return match ($driver) {
            null => self::Undefined,
            'database' => $connection === 'sqlite' ? self::SingleServer : self::Shared,
            'redis', 'memcached', 'dynamodb' => self::Shared,
            'file', 'apc', 'octane' => self::SingleServer,
            'array', 'null' => $counts ? self::PerRequest : self::Uncached,
            default => self::Unknown,
        };
    }

    /**
     * How the database keeps the rules, logs and settings, from the
     * connection's driver (null when it is not defined): an sqlite file
     * is read by one server only.
     */
    public static function ofDatabase(?string $driver): self
    {
        return match ($driver) {
            null => self::Undefined,
            'sqlite' => self::SingleServer,
            default => self::Database,
        };
    }
}
