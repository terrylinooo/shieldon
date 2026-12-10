<?php

declare(strict_types=1);

use Shieldon\Core\Dns\SystemResolver;

it('returns nothing for input that is not an address or hostname, without a lookup', function () {
    $resolver = new SystemResolver;

    expect($resolver->hostname('not-an-ip'))->toBeNull()
        ->and($resolver->hostname(''))->toBeNull()
        ->and($resolver->hostname('192.0.2.1/24'))->toBeNull()
        ->and($resolver->addresses(''))->toBe([])
        ->and($resolver->addresses('192.0.2.1'))->toBe([])
        ->and($resolver->addresses('2001:db8::1'))->toBe([])
        ->and($resolver->addresses('bad host name'))->toBe([])
        ->and($resolver->addresses('-leading-dash.example.com'))->toBe([]);
});
