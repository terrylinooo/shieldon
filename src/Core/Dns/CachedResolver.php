<?php

declare(strict_types=1);

namespace Shieldon\Core\Dns;

use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Net\Hostname;

/**
 * Caches another resolver's answers in a PSR-16 cache.
 *
 * Negative answers are cached too, so a flood of requests from addresses
 * without PTR records does not turn into a flood of DNS queries. They are
 * kept for $negativeTtl seconds only: the HostnameResolver contract reports
 * a failed lookup (a timeout) the same way as a missing record, and a real
 * crawler should not be locked out for the full $ttl by one timeout.
 *
 * Cache keys are hashes, which keeps them inside PSR-16's allowed
 * characters. They are per address, so the cache alone does not stop a
 * client that rotates addresses; TrustedBotRule rations its lookups itself.
 */
final readonly class CachedResolver implements HostnameResolver
{
    /**
     * @throws InvalidArgumentException when a TTL is below one second.
     */
    public function __construct(
        private HostnameResolver $resolver,
        private CacheInterface $cache,
        private int $ttl = 3600,
        private string $prefix = 'shieldon.dns.',
        private int $negativeTtl = 300,
    ) {
        if ($ttl < 1 || $negativeTtl < 1) {
            throw new InvalidArgumentException('DNS cache TTLs must be at least one second.');
        }
    }

    public function hostname(string $ip): ?string
    {
        $key = $this->prefix.'ptr.'.substr(hash('sha256', $ip), 0, 40);
        $cached = $this->cache->get($key);

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $hostname = $this->resolver->hostname($ip);
        $this->cache->set($key, $hostname ?? '', $hostname === null ? $this->negativeTtl : $this->ttl);

        return $hostname;
    }

    public function addresses(string $hostname): array
    {
        $key = $this->prefix.'addr.'.substr(hash('sha256', Hostname::normalize($hostname)), 0, 40);
        $cached = $this->cache->get($key);

        if (is_array($cached) && array_is_list($cached) && array_filter($cached, 'is_string') === $cached) {
            /** @var list<string> $cached */
            return $cached;
        }

        $addresses = $this->resolver->addresses($hostname);
        $this->cache->set($key, $addresses, $addresses === [] ? $this->negativeTtl : $this->ttl);

        return $addresses;
    }
}
