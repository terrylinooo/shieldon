<?php

declare(strict_types=1);

namespace Shieldon\Core\Dns;

use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Net\IpAddress;

/**
 * The forward half of forward-confirmed reverse DNS (FCrDNS).
 *
 * A PTR record is chosen by whoever controls the address's reverse zone, so
 * on its own it proves nothing. The hostname's A and AAAA records are chosen
 * by the owner of the domain; when they point back to the address, the
 * domain owner vouches for it.
 */
final class ForwardConfirmation
{
    /**
     * Whether $hostname resolves to $ip.
     */
    public static function pointsBack(HostnameResolver $resolver, string $hostname, string $ip): bool
    {
        foreach ($resolver->addresses($hostname) as $address) {
            if (IpAddress::equals($address, $ip)) {
                return true;
            }
        }

        return false;
    }
}
