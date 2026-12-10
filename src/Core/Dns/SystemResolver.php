<?php

declare(strict_types=1);

namespace Shieldon\Core\Dns;

use Closure;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Net\Hostname;
use Shieldon\Core\Net\IpAddress;

/**
 * Resolves through the operating system's resolver.
 *
 * Lookups block, and their timeout is the system's (resolv.conf), so wrap
 * this in CachedResolver on any real site.
 *
 * The two lookups can be replaced, for tests or for a resolver library that
 * mimics the PHP functions; by default they are gethostbyaddr() and
 * dns_get_record().
 */
final readonly class SystemResolver implements HostnameResolver
{
    /** @var Closure(string): (string|false) */
    private Closure $reverse;

    /** @var Closure(string): (array<array-key, mixed>|false) */
    private Closure $forward;

    /**
     * @param  (callable(string): (string|false))|null  $reverse  an IP address to its hostname, or false
     * @param  (callable(string): (array<array-key, mixed>|false))|null  $forward  a hostname to its A and AAAA records as dns_get_record() returns them, or false
     */
    public function __construct(?callable $reverse = null, ?callable $forward = null)
    {
        $this->reverse = $reverse === null ? gethostbyaddr(...) : $reverse(...);
        $this->forward = $forward === null
            ? static fn (string $hostname): array|false => dns_get_record($hostname, DNS_A | DNS_AAAA)
            : $forward(...);
    }

    public function hostname(string $ip): ?string
    {
        // ::ffff:192.0.2.1 is queried as 192.0.2.1. glibc does that by itself,
        // musl (Alpine) asks ip6.arpa and finds nothing.
        $ip = IpAddress::canonical($ip);

        if ($ip === null) {
            return null;
        }

        $hostname = self::quietly(fn (): mixed => ($this->reverse)($ip));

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

        $records = self::quietly(fn (): mixed => ($this->forward)($hostname));

        if (! is_array($records)) {
            return [];
        }

        $addresses = [];

        foreach ($records as $record) {
            $address = is_array($record) ? $record['ip'] ?? $record['ipv6'] ?? null : null;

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
