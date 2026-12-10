<?php

declare(strict_types=1);

namespace Shieldon\Core\Dns;

use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Net\Hostname;
use Shieldon\Core\Net\IpAddress;

/**
 * Resolves through the operating system's resolver.
 *
 * Lookups block, and their timeout is the system's (resolv.conf), so wrap
 * this in CachedResolver on any real site.
 */
final readonly class SystemResolver implements HostnameResolver
{
    public function hostname(string $ip): ?string
    {
        // ::ffff:192.0.2.1 is queried as 192.0.2.1. glibc does that by itself,
        // musl (Alpine) asks ip6.arpa and finds nothing.
        $ip = IpAddress::canonical($ip);

        if ($ip === null) {
            return null;
        }

        $hostname = self::quietly(static fn (): string|false => gethostbyaddr($ip));

        // gethostbyaddr() returns the address itself when there is no PTR record.
        if (! is_string($hostname) || $hostname === $ip || ! self::isHostname($hostname)) {
            return null;
        }

        return Hostname::normalize($hostname);
    }

    public function addresses(string $hostname): array
    {
        $hostname = Hostname::normalize($hostname);

        if (! self::isHostname($hostname)) {
            return [];
        }

        $records = self::quietly(static fn (): array|false => dns_get_record($hostname, DNS_A | DNS_AAAA));

        if (! is_array($records)) {
            return [];
        }

        $addresses = [];

        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;

            if (is_string($address) && filter_var($address, FILTER_VALIDATE_IP) !== false) {
                $addresses[] = $address;
            }
        }

        return array_values(array_unique($addresses));
    }

    private static function isHostname(string $hostname): bool
    {
        return $hostname !== ''
            && filter_var($hostname, FILTER_VALIDATE_IP) === false
            && filter_var($hostname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    /**
     * Run a lookup without letting its warnings reach an error handler that
     * turns them into exceptions (Laravel does).
     *
     * @template T
     *
     * @param  callable(): T  $lookup
     * @return T
     */
    private static function quietly(callable $lookup): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $lookup();
        } finally {
            restore_error_handler();
        }
    }
}
