<?php

declare(strict_types=1);

use Shieldon\Core\Net\IpRange;

it('gives the canonical CIDR form, the prefix and the family', function (string $notation, string $cidr, int $prefix, bool $ipv4) {
    $range = IpRange::parse($notation);

    expect($range->cidr())->toBe($cidr)
        ->and($range->prefix())->toBe($prefix)
        ->and($range->isIpv4())->toBe($ipv4);
})->with([
    'address' => ['192.0.2.1', '192.0.2.1/32', 32, true],
    'range, host bits set' => ['192.0.2.77/24', '192.0.2.0/24', 24, true],
    'IPv6 written long' => ['2001:0DB8:0000::0001', '2001:db8::1/128', 128, false],
    'IPv6 range' => ['2001:db8:1:2::/48', '2001:db8:1::/48', 48, false],
    'IPv4-mapped' => ['::ffff:192.0.2.1', '192.0.2.1/32', 32, true],
]);

it('says whether two ranges share an address', function (string $a, string $b, bool $overlap) {
    expect(IpRange::parse($a)->overlaps(IpRange::parse($b)))->toBe($overlap)
        ->and(IpRange::parse($b)->overlaps(IpRange::parse($a)))->toBe($overlap);
})->with([
    'address in range' => ['10.1.2.3', '10.0.0.0/8', true],
    'same address' => ['8.8.8.8', '8.8.8.8/32', true],
    'disjoint' => ['10.0.0.0/8', '11.0.0.0/8', false],
    'nested IPv6' => ['2001:db8::/32', '2001:db8:1::/48', true],
    'IPv4 and IPv6' => ['0.0.0.0/0', '::/0', false],
]);
