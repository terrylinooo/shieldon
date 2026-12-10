<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->store = new InMemoryCounterStore($this->clock);
});

it('counts up from zero', function () {
    expect($this->store->get('a'))->toBe(0)
        ->and($this->store->increment('a', 10))->toBe(1)
        ->and($this->store->increment('a', 10))->toBe(2)
        ->and($this->store->get('a'))->toBe(2)
        ->and($this->store->get('b'))->toBe(0);
});

it('expires a counter ttl seconds after it was created, not after its last hit', function () {
    $this->store->increment('a', 10);
    $this->clock->advance(9);
    $this->store->increment('a', 10);

    expect($this->store->get('a'))->toBe(2);

    $this->clock->advance(1);

    expect($this->store->get('a'))->toBe(0)
        ->and($this->store->increment('a', 10))->toBe(1);
});

it('forgets a counter', function () {
    $this->store->increment('a', 10);
    $this->store->forget('a');
    $this->store->forget('missing');

    expect($this->store->get('a'))->toBe(0);
});

it('rejects a ttl below one second', function () {
    $this->store->increment('a', 0);
})->throws(InvalidArgumentException::class);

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
    $this->clock->advance(30);
    $this->store->touch('p', 'bob', 60);
    $this->clock->advance(31);

    expect($this->store->touch('p', 'bob', 60))->toBe(1)
        ->and($this->store->touch('p', 'alice', 60))->toBe(2);
});

it('keeps a member that was idle exactly the ttl', function () {
    $this->store->touch('p', 'alice', 60);
    $this->store->touch('p', 'bob', 60);
    $this->clock->advance(60);

    expect($this->store->touch('p', 'bob', 60))->toBe(2);
});

it('handles numeric member names', function () {
    expect($this->store->touch('p', '123', 60))->toBe(1)
        ->and($this->store->touch('p', '456', 60))->toBe(2)
        ->and($this->store->touch('p', '123', 60))->toBe(1);
});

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
