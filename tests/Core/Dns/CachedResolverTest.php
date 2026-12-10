<?php

declare(strict_types=1);

use Shieldon\Core\Dns\CachedResolver;
use Shieldon\Tests\Core\Fakes\ArrayCache;
use Shieldon\Tests\Core\Fakes\FakeResolver;

beforeEach(function () {
    $this->inner = new FakeResolver(['192.0.2.1' => 'host.example.com'], ['host.example.com' => ['192.0.2.1', '2001:db8::1']]);
    $this->cache = new ArrayCache;
    $this->resolver = new CachedResolver($this->inner, $this->cache, ttl: 600);
});

it('asks the inner resolver once per address and hostname', function () {
    for ($i = 0; $i < 3; $i++) {
        expect($this->resolver->hostname('192.0.2.1'))->toBe('host.example.com')
            ->and($this->resolver->addresses('host.example.com'))->toBe(['192.0.2.1', '2001:db8::1']);
    }

    expect($this->inner->lookups)->toBe(['ptr 192.0.2.1', 'addr host.example.com'])
        ->and(array_unique($this->cache->ttls))->toBe([array_key_first($this->cache->ttls) => 600]);
});

it('caches negative answers too', function () {
    $this->resolver->hostname('192.0.2.9');
    $this->resolver->addresses('nowhere.example.com');

    expect($this->resolver->hostname('192.0.2.9'))->toBeNull()
        ->and($this->resolver->addresses('nowhere.example.com'))->toBe([])
        ->and($this->inner->lookups)->toHaveCount(2);
});

it('keeps negative answers for the shorter negative TTL', function () {
    $resolver = new CachedResolver($this->inner, $this->cache, ttl: 600, negativeTtl: 30);

    $resolver->hostname('192.0.2.1');
    $resolver->hostname('192.0.2.9');
    $resolver->addresses('nowhere.example.com');

    expect(array_values($this->cache->ttls))->toBe([600, 30, 30]);
});

it('rejects a TTL below one second', function (int $ttl, int $negativeTtl) {
    new CachedResolver($this->inner, $this->cache, ttl: $ttl, negativeTtl: $negativeTtl);
})->throws(InvalidArgumentException::class)->with([[0, 300], [600, 0]]);

it('uses PSR-16 safe keys for IPv6 addresses', function () {
    $this->resolver->hostname('2001:db8::1');

    foreach (array_keys($this->cache->values) as $key) {
        expect($key)->toMatch('/^[A-Za-z0-9_.]+$/');
    }
});

it('ignores corrupt cache entries', function () {
    $this->resolver->addresses('host.example.com');
    $key = array_key_first($this->cache->values);
    $this->cache->values[$key] = ['a' => 1];

    expect($this->resolver->addresses('host.example.com'))->toBe(['192.0.2.1', '2001:db8::1'])
        ->and($this->inner->lookups)->toHaveCount(2);
});
