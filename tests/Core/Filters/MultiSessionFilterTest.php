<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->filter = new MultiSessionFilter(new InMemoryCounterStore($this->clock), limit: 2, window: 600);
});

it('lets a browser that keeps its session through', function () {
    for ($i = 0; $i < 10; $i++) {
        expect($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 'abc')))->toBeNull();
    }
});

it('challenges a client that opens a new session on every request', function () {
    expect($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's2')))->toBeNull();

    $verdict = $this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's3'));

    expect($verdict?->action)->toBe(Action::Challenge)
        ->and($verdict?->reason)->toBe(Reason::TooManySessions)
        // The first sessions keep working.
        ->and($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's1')))->toBeNull()
        // Another client is unaffected.
        ->and($this->filter->inspect(new Visitor('192.0.2.2', sessionId: 's9')))->toBeNull();
});

it('forgets sessions idle longer than the window', function () {
    $this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's1'));
    $this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's2'));
    $this->clock->advance(601);

    expect($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's3')))->toBeNull();
});

it('ignores visitors without a session', function () {
    for ($i = 0; $i < 5; $i++) {
        expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
            ->and($this->filter->inspect(new Visitor('192.0.2.1', sessionId: '')))->toBeNull();
    }
});

it('rejects a limit or window below one', function () {
    new MultiSessionFilter(new InMemoryCounterStore, limit: 0);
})->throws(InvalidArgumentException::class);

it('starts the client over after a passed challenge, and only that client', function () {
    foreach (['s1', 's2', 's3'] as $session) {
        $this->filter->inspect(new Visitor('192.0.2.1', sessionId: $session));
    }

    $this->filter->inspect(new Visitor('192.0.2.2', sessionId: 'o1'));
    $this->filter->inspect(new Visitor('192.0.2.2', sessionId: 'o2'));
    $this->filter->reset(new Visitor('192.0.2.1'));

    expect($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's3')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's4')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1', sessionId: 's5'))?->reason)->toBe(Reason::TooManySessions)
        ->and($this->filter->inspect(new Visitor('192.0.2.2', sessionId: 'o3'))?->reason)->toBe(Reason::TooManySessions);
});
