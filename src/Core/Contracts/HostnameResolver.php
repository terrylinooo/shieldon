<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

/**
 * DNS lookups used by the rDNS and trusted bot rules.
 *
 * Implementations must not throw on lookup failures: a failed lookup is
 * reported as "no record".
 */
interface HostnameResolver
{
    /**
     * The PTR hostname of an IP address, lower-cased without a trailing dot,
     * or null when there is no record or the lookup fails.
     */
    public function hostname(string $ip): ?string;

    /**
     * The A and AAAA addresses of a hostname, or an empty list when there
     * are none or the lookup fails.
     *
     * @return list<string>
     */
    public function addresses(string $hostname): array;
}
