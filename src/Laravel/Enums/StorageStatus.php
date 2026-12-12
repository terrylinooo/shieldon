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
    /** In a store every server shares: redis, memcached, database or dynamodb. */
    case Shared = 'shared';

    /** In a store of one server: file, apc or octane. Fine on a single server. */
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
     */
    public static function ofCache(?string $driver, bool $counts): self
    {
        return match ($driver) {
            null => self::Undefined,
            'redis', 'memcached', 'database', 'dynamodb' => self::Shared,
            'file', 'apc', 'octane' => self::SingleServer,
            'array', 'null' => $counts ? self::PerRequest : self::Uncached,
            default => self::Unknown,
        };
    }
}
