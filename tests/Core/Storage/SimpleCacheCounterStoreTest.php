<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Storage\SimpleCache\SimpleCacheCounterStore;
use Shieldon\Tests\Core\Fakes\ArrayCache;

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->cache = new ArrayCache;
    $this->store = new SimpleCacheCounterStore($this->cache, $this->clock);
});

// ArrayCache never expires entries, so these also prove the store checks
// expiry itself instead of trusting the cache to drop entries on time.
counterStoreContract();

it('uses keys every PSR-16 cache accepts', function () {
    $this->store->increment('shieldon:frequency:60:2001:db8::/64:{weird}@(key)', 10);
    $this->store->touch(str_repeat('p', 500), 'member', 60);

    foreach (array_keys($this->cache->values) as $key) {
        expect(strlen($key))->toBeLessThanOrEqual(64)
            ->and($key)->toMatch('/^[A-Za-z0-9_.]+$/');
    }
});

it('keeps pool members as hashes, so session ids never reach the cache', function () {
    $this->store->touch('online', 'session-id-1234', 60);

    expect(serialize($this->cache->values))->not->toContain('session-id-1234')
        ->and($this->store->touch('online', 'session-id-1234', 60))->toBe(1);
});

it('gives each counter the rest of its window as the cache ttl', function () {
    $this->store->increment('a', 60);
    $this->clock->advance(45);
    $this->store->increment('a', 60);

    expect(array_values($this->cache->ttls))->toBe([15]);
});

it('treats a corrupt entry as missing', function () {
    $this->store->increment('a', 60);
    $key = array_key_first($this->cache->values);
    $this->cache->values[$key] = 'garbage';

    expect($this->store->get('a'))->toBe(0)
        ->and($this->store->increment('a', 60))->toBe(1);
});

it('rejects a prefix that could break cache keys', function (string $prefix) {
    new SimpleCacheCounterStore(new ArrayCache, prefix: $prefix);
})->throws(InvalidArgumentException::class)->with(['a:b', 'a/b', "app\n", str_repeat('p', 17)]);
