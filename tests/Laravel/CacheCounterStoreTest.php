<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Lock;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Support\CarbonClock;
use Shieldon\Tests\Laravel\Fixtures\CarbonTestClock;
use Shieldon\Tests\Laravel\Fixtures\LocklessStore;

beforeEach(function () {
    $this->clock = new CarbonTestClock;
    $this->store = new CacheCounterStore(Cache::store('array'), $this->clock);
});

describe('array store', fn () => counterStoreContract());

describe('file store', function () {
    beforeEach(function () {
        config()->set('cache.stores.file.path', $this->path = sys_get_temp_dir().'/shieldon-counters-'.uniqid());
        $this->store = new CacheCounterStore(Cache::store('file'), $this->clock);
    });

    afterEach(fn () => (new Filesystem)->deleteDirectory($this->path));

    counterStoreContract();
});

describe('store without locks', function () {
    beforeEach(function () {
        $this->store = new CacheCounterStore(new Repository(new LocklessStore), $this->clock);
    });

    counterStoreContract();
});

it('updates the pool anyway when its lock cannot be had in time', function () {
    $cache = new Repository(new class extends ArrayStore
    {
        public function lock($name, $seconds = 0, $owner = null)
        {
            return new class($name, $seconds, $owner) extends Lock
            {
                public function acquire()
                {
                    return false;
                }

                public function release()
                {
                    return false;
                }

                public function forceRelease() {}

                protected function getCurrentOwner()
                {
                    return 'someone else';
                }

                // What Lock::block() throws once its wait is over, without the wait.
                public function block($seconds, $callback = null)
                {
                    throw new LockTimeoutException;
                }
            };
        }
    });
    $store = new CacheCounterStore($cache, $this->clock);

    expect($store->touch('pool', 'alice', 60))->toBe(1)
        ->and($store->touch('pool', 'bob', 60))->toBe(2);

    $store->forgetPool('pool');

    expect($store->touch('pool', 'bob', 60))->toBe(1);
});

it('is the default counter store, on the configured cache store', function () {
    config()->set('shieldon.counters.cache_store', 'file');

    expect(app(CounterStore::class))->toBeInstanceOf(CacheCounterStore::class);
});

it('rejects a cache store that is not a name', function () {
    config()->set('shieldon.counters.cache_store', 5);

    app(CounterStore::class);
})->throws(InvalidArgumentException::class, 'shieldon.counters.cache_store must be a store name or null.');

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

    $this->clock->advance(10);

    expect($store->get('a'))->toBe(0);
});

it('ignores a corrupt pool entry', function () {
    Cache::store('array')->put('shieldon:pool:p', ['alice' => 'yesterday', 'bob' => $this->clock->now()->getTimestamp()], 60);

    expect($this->store->touch('p', 'carol', 60))->toBe(2);
});

it('keeps pool members as hashes, so session ids never reach the cache', function () {
    $this->store->touch('online', 'session-id-1234', 60);

    expect(array_keys(Cache::store('array')->get('shieldon:pool:online')))->toBe([hash('sha256', 'session-id-1234')])
        ->and($this->store->touch('online', 'session-id-1234', 60))->toBe(1);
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
