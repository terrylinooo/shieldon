<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Contracts\HostnameResolver;

/**
 * A resolver answering from fixed maps, recording every lookup.
 */
final class FakeResolver implements HostnameResolver
{
    /** @var list<string> */
    public array $lookups = [];

    /**
     * @param  array<string, string>  $ptr  IP => hostname
     * @param  array<string, list<string>>  $addresses  hostname => IPs
     */
    public function __construct(private array $ptr = [], private array $addresses = []) {}

    public function hostname(string $ip): ?string
    {
        $this->lookups[] = 'ptr '.$ip;

        return $this->ptr[$ip] ?? null;
    }

    public function addresses(string $hostname): array
    {
        $this->lookups[] = 'addr '.$hostname;

        return $this->addresses[$hostname] ?? [];
    }
}
