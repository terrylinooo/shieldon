<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\RefererFilter;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->filter = new RefererFilter(new InMemoryCounterStore($this->clock), $this->clock, limit: 2, window: 3600);
});

it('passes requests with a referer without counting them', function () {
    for ($i = 0; $i < 10; $i++) {
        expect($this->filter->inspect(new Visitor('192.0.2.1', headers: ['Referer' => 'https://example.com/'])))->toBeNull();
    }
});

it('challenges a client that keeps arriving without a referer', function () {
    expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1', headers: ['Referer' => ' '])))->toBeNull();

    $verdict = $this->filter->inspect(new Visitor('192.0.2.1'));

    expect($verdict?->action)->toBe(Action::Challenge)
        ->and($verdict?->reason)->toBe(Reason::MissingReferer)
        ->and($verdict?->context['retry_after'])->toBe(3600)
        ->and($this->filter->inspect(new Visitor('192.0.2.2')))->toBeNull();
});

it('rejects a limit below one', function () {
    new RefererFilter(new InMemoryCounterStore, new FrozenClock, limit: 0);
})->throws(InvalidArgumentException::class);

it('starts the count of the client over when reset', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->filter->inspect(new Visitor('192.0.2.1'));
    }

    $this->filter->reset(new Visitor('192.0.2.1'));

    expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1'))?->action)->toBe(Action::Challenge);
});
