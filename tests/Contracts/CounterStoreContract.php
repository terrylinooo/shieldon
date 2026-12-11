<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Enums\AlertKind;

/**
 * The CounterStore contract, run against every implementation.
 *
 * The calling test sets $this->store (the CounterStore) and $this->clock,
 * a clock with advance(int $seconds) that the store reads.
 */
function counterStoreContract(): void
{
    it('counts up from zero', function () {
        expect($this->store->get('a'))->toBe(0)
            ->and($this->store->increment('a', 10))->toBe(1)
            ->and($this->store->increment('a', 10))->toBe(2)
            ->and($this->store->get('a'))->toBe(2)
            ->and($this->store->get('b'))->toBe(0);
    });

    it('keeps counters apart', function () {
        $this->store->increment('shieldon:frequency:60:192.0.2.1:1', 10);
        $this->store->increment('shieldon:frequency:60:2001:db8::/64:1', 10);
        $this->store->increment('shieldon:frequency:60:2001:db8::/64:1', 10);

        expect($this->store->get('shieldon:frequency:60:192.0.2.1:1'))->toBe(1)
            ->and($this->store->get('shieldon:frequency:60:2001:db8::/64:1'))->toBe(2);
    });

    it('keeps long keys apart', function () {
        $long = str_repeat('k', 300);

        $this->store->increment($long.'a', 10);
        $this->store->increment($long.'b', 10);
        $this->store->increment($long.'b', 10);

        expect($this->store->get($long.'a'))->toBe(1)
            ->and($this->store->get($long.'b'))->toBe(2);
    });

    it('expires a counter ttl seconds after it was created, not after its last hit', function () {
        $this->store->increment('a', 10);
        $this->clock->advance(9);
        $this->store->increment('a', 10);

        expect($this->store->get('a'))->toBe(2);

        $this->clock->advance(1);

        expect($this->store->get('a'))->toBe(0)
            ->and($this->store->increment('a', 10))->toBe(1)
            ->and($this->store->get('a'))->toBe(1);
    });

    it('forgets a counter', function () {
        $this->store->increment('a', 10);
        $this->store->forget('a');
        $this->store->forget('missing');

        expect($this->store->get('a'))->toBe(0)
            ->and($this->store->increment('a', 10))->toBe(1);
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
        $this->clock->advance(30);
        $this->store->touch('p', 'bob', 60);
        $this->clock->advance(31);

        expect($this->store->touch('p', 'bob', 60))->toBe(1)
            ->and($this->store->touch('p', 'alice', 60))->toBe(2)
            ->and($this->store->touch('p', 'bob', 60))->toBe(1);
    });

    it('keeps a member that was idle exactly the ttl', function () {
        $this->store->touch('p', 'alice', 60);
        $this->store->touch('p', 'bob', 60);
        $this->clock->advance(60);

        expect($this->store->touch('p', 'bob', 60))->toBe(2);
    });

    it('handles numeric and arbitrary member names', function () {
        expect($this->store->touch('p', '123', 60))->toBe(1)
            ->and($this->store->touch('p', "a:b/c d\0é{}", 60))->toBe(2)
            ->and($this->store->touch('p', '456', 60))->toBe(3)
            ->and($this->store->touch('p', '123', 60))->toBe(1)
            ->and($this->store->touch('p', "a:b/c d\0é{}", 60))->toBe(2);
    });

    it('forgets a whole pool and leaves the others', function () {
        $this->store->touch('p', 'alice', 60);
        $this->store->touch('p', 'bob', 60);
        $this->store->touch('other', 'carol', 60);
        $this->store->forgetPool('p');
        $this->store->forgetPool('missing');

        expect($this->store->touch('p', 'bob', 60))->toBe(1)
            ->and($this->store->touch('p', 'alice', 60))->toBe(2)
            ->and($this->store->touch('other', 'dave', 60))->toBe(2);
    });

    // AlertThrottle's guarantees rest on increment() counting from 1 on
    // this store: one first alert per window, each summary claimed once.
    it('backs AlertThrottle: one first alert per window, one summary', function () {
        $worker = new AlertThrottle($this->store, $this->clock, window: 600);
        $other = new AlertThrottle($this->store, $this->clock, window: 600);

        expect($worker->hit(AlertKind::BanEscalated)->send)->toBeTrue()
            ->and($other->hit(AlertKind::BanEscalated)->send)->toBeFalse()
            ->and($worker->hit(AlertKind::BanEscalated)->send)->toBeFalse()
            ->and($other->due([AlertKind::BanEscalated]))->toBe([]);

        $this->clock->advance(600);
        $due = $other->due([AlertKind::BanEscalated, AlertKind::TemporaryBan]);

        expect(array_map(fn ($summary) => [$summary->kind, $summary->count], $due))->toBe([[AlertKind::BanEscalated, 2]])
            ->and($worker->due([AlertKind::BanEscalated]))->toBe([]);

        $next = $worker->hit(AlertKind::BanEscalated);

        expect($next->send)->toBeTrue()
            ->and($next->summary)->toBeNull()
            ->and($other->hit(AlertKind::BanEscalated)->send)->toBeFalse();
    });

    it('forgets a pool with a long name', function () {
        $long = str_repeat('p', 300);
        $this->store->touch($long, 'alice', 60);
        $this->store->forgetPool($long);

        expect($this->store->touch($long, 'bob', 60))->toBe(1);
    });
}
