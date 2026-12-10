<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->store = new InMemoryCounterStore($this->clock);
});

counterStoreContract();

it('sweeps expired counters and idle pool members to bound memory', function () {
    $this->store->touch('idle-pool', 'someone', 5);

    for ($i = 0; $i < 998; $i++) {
        $this->store->increment('key'.$i, 5);
    }

    $this->clock->advance(10);
    $this->store->increment('trigger', 5); // the 1000th write (touch + 998 + this) sweeps

    $counters = (fn () => $this->counters)->call($this->store);
    $pools = (fn () => $this->pools)->call($this->store);

    expect($counters)->toHaveCount(1)->toHaveKey('trigger')
        ->and($pools)->toBeEmpty();
});

it('keeps the pool members that are still active when it sweeps', function () {
    $this->store->touch('pool', 'old', 60);
    $this->clock->advance(30);
    $this->store->touch('pool', 'recent', 60);

    for ($i = 0; $i < 997; $i++) {
        $this->store->increment('key'.$i, 5);
    }

    $this->clock->advance(40);
    $this->store->increment('trigger', 5); // the 1000th write sweeps

    $pools = (fn () => $this->pools)->call($this->store);

    expect(array_keys($pools))->toBe(['pool'])
        ->and(array_keys($pools['pool']))->toBe([hash('sha256', 'recent')])
        ->and($this->store->touch('pool', 'recent', 60))->toBe(1);
});
