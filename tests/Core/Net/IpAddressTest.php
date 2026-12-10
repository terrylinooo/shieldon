<?php

declare(strict_types=1);

use Shieldon\Core\Net\IpAddress;

it('writes addresses in canonical form', function (string $ip, ?string $canonical) {
    expect(IpAddress::canonical($ip))->toBe($canonical);
})->with([
    'IPv4' => ['192.0.2.1', '192.0.2.1'],
    'IPv6 upper case, uncompressed' => ['2001:DB8:0:0:0:0:0:1', '2001:db8::1'],
    'IPv4-mapped' => ['::ffff:192.0.2.1', '192.0.2.1'],
    'IPv4-mapped in hex' => ['::FFFF:C000:0201', '192.0.2.1'],
    'not an address' => ['192.0.2.300', null],
    'a range' => ['192.0.2.0/24', null],
]);

it('keys clients by IPv4 address or IPv6 network', function (string $ip, int $prefix, string $key) {
    expect(IpAddress::clientKey($ip, $prefix))->toBe($key);
})->with([
    'IPv4' => ['192.0.2.1', 64, '192.0.2.1'],
    'IPv4-mapped' => ['::ffff:192.0.2.1', 64, '192.0.2.1'],
    'IPv6 /64' => ['2001:db8:1:2:3:4:5:6', 64, '2001:db8:1:2::/64'],
    'IPv6 /48' => ['2001:db8:1:2:3:4:5:6', 48, '2001:db8:1::/48'],
    'IPv6 whole' => ['2001:DB8::1', 128, '2001:db8::1'],
    'not an address, kept as given' => ['unknown', 64, 'unknown'],
]);
