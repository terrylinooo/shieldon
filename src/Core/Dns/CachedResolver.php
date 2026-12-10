<?php

declare(strict_types=1);

namespace Shieldon\Core\Dns;

use Psr\SimpleCache\CacheInterface;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Net\Hostname;

/**
 * Caches another resolver's answers in a PSR-16 cache.
 *
 * Negative answers are cached too, so a flood of requests from addresses
 * without PTR records does not turn into a flood of DNS queries. Cache keys
 * are hashes, which keeps them inside PSR-16's allowed characters.
 */
final readonly class CachedResolver implements HostnameResolver
{
    public function __construct(
        private HostnameResolver $resolver,
        private CacheInterface $cache,
        private int $ttl = 3600,
        private string $prefix = 'shieldon.dns.',
    ) {}

    public function hostname(string $ip): ?string
    {
        $key = $this->prefix.'ptr.'.sha1($ip);
        $cached = $this->cache->get($key);

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $hostname = $this->resolver->hostname($ip);
        $this->cache->set($key, $hostname ?? '', $this->ttl);

        return $hostname;
    }

    public function addresses(string $hostname): array
    {
        $key = $this->prefix.'addr.'.sha1(Hostname::normalize($hostname));
        $cached = $this->cache->get($key);

        if (is_array($cached) && array_is_list($cached) && array_filter($cached, 'is_string') === $cached) {
            /** @var list<string> $cached */
            return $cached;
        }

        $addresses = $this->resolver->addresses($hostname);
        $this->cache->set($key, $addresses, $this->ttl);

        return $addresses;
    }
}
