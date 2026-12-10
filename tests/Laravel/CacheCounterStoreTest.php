<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Support\CarbonClock;

beforeEach(function () {
    $this->freezeTime();
    $this->store = new CacheCounterStore(Cache::store('array'), new CarbonClock);
});

it('is the default counter store, on the configured cache store', function () {
    config()->set('shieldon.counters.cache_store', 'file');

    expect(app(CounterStore::class))->toBeInstanceOf(CacheCounterStore::class);
});

it('rejects a cache store that is not a name', function () {
    config()->set('shieldon.counters.cache_store', 5);

    app(CounterStore::class);
})->throws(InvalidArgumentException::class, 'shieldon.counters.cache_store must be a store name or null.');

it('counts up from zero', function () {
    expect($this->store->get('a'))->toBe(0)
        ->and($this->store->increment('a', 10))->toBe(1)
        ->and($this->store->increment('a', 10))->toBe(2)
        ->and($this->store->get('a'))->toBe(2)
        ->and($this->store->get('b'))->toBe(0);
});

it('expires a counter ttl seconds after it was created, not after its last hit', function () {
    $this->store->increment('a', 10);
    $this->travel(9)->seconds();
    $this->store->increment('a', 10);

    expect($this->store->get('a'))->toBe(2);

    $this->travel(1)->seconds();

    expect($this->store->get('a'))->toBe(0)
        ->and($this->store->increment('a', 10))->toBe(1);
});

it('restarts a counter that expired between add and increment with its ttl', function () {
    // add() always failing is what a store sees when the key expires right after it.
    $cache = new Repository(new class extends ArrayStore
    {
        public function add($key, $value, $seconds)
        {
            return false;
        }
    });
    $store = new CacheCounterStore($cache, new CarbonClock);

    expect($store->increment('a', 10))->toBe(1)
        ->and($store->get('a'))->toBe(1);

    $this->travel(10)->seconds();

    expect($store->get('a'))->toBe(0);
});

it('forgets a counter', function () {
    $this->store->increment('a', 10);
    $this->store->forget('a');
    $this->store->forget('missing');

    expect($this->store->get('a'))->toBe(0);
});

it('rejects a ttl below one second', function (string $method) {
    $method === 'increment' ? $this->store->increment('a', 0) : $this->store->touch('p', 'a', 0);
})->throws(InvalidArgumentException::class)->with(['increment', 'touch']);

it('orders pool members by arrival and keeps their place while active', function () {
    expect($this->store->touch('p', 'alice', 60))->toBe(1)
        ->and($this->store->touch('p', 'bob', 60))->toBe(2)
        ->and($this->store->touch('p', 'carol', 60))->toBe(3)
        ->and($this->store->touch('p', 'alice', 60))->toBe(1)
        ->and($this->store->touch('p', 'bob', 60))->toBe(2)
        ->and($this->store->touch('other', 'carol', 60))->toBe(1);
});

it('drops members that were idle longer than the ttl and moves the rest up', function () {
    $this->store->touch('p', 'alice', 60);
    $this->travel(30)->seconds();
    $this->store->touch('p', 'bob', 60);
    $this->travel(31)->seconds();

    expect($this->store->touch('p', 'bob', 60))->toBe(1)
        ->and($this->store->touch('p', 'alice', 60))->toBe(2);
});

it('keeps a member that was idle exactly the ttl', function () {
    $this->store->touch('p', 'alice', 60);
    $this->store->touch('p', 'bob', 60);
    $this->travel(60)->seconds();

    expect($this->store->touch('p', 'bob', 60))->toBe(2);
});

it('handles numeric member names', function () {
    expect($this->store->touch('p', '123', 60))->toBe(1)
        ->and($this->store->touch('p', '456', 60))->toBe(2)
        ->and($this->store->touch('p', '123', 60))->toBe(1);
});

it('ignores a corrupt pool entry', function () {
    Cache::store('array')->put('shieldon:pool:p', ['alice' => 'yesterday', 'bob' => time()], 60);

    expect($this->store->touch('p', 'carol', 60))->toBe(2);
});

it('shares counters between containers that use the same cache', function () {
    config()->set('cache.default', 'file');
    config()->set('cache.stores.file.path', $path = sys_get_temp_dir().'/shieldon-counters-'.uniqid());

    try {
        $first = new CacheCounterStore(Cache::store('file'), new CarbonClock);
        $first->increment('a', 60);
        $first->touch('p', 'alice', 60);

        app('cache')->forgetDriver('file');
        $second = new CacheCounterStore(Cache::store('file'), new CarbonClock);

        expect($second->increment('a', 60))->toBe(2)
            ->and($second->touch('p', 'bob', 60))->toBe(2);
    } finally {
        (new Filesystem)->deleteDirectory($path);
    }
});
