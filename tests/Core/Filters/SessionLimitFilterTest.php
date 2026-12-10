<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->filter = new SessionLimitFilter(new InMemoryCounterStore($this->clock), limit: 2, period: 300);
});

function online(SessionLimitFilter $filter, string $session): ?Verdict
{
    return $filter->inspect(new Visitor('192.0.2.1', sessionId: $session));
}

it('admits exactly the limit and queues the rest in order', function () {
    expect(online($this->filter, 'a'))->toBeNull()
        ->and(online($this->filter, 'b'))->toBeNull();

    $c = online($this->filter, 'c');
    $d = online($this->filter, 'd');

    expect($c?->action)->toBe(Action::Queue)
        ->and($c?->reason)->toBe(Reason::OnlineLimitReached)
        ->and($c?->context)->toBe(['position' => 1, 'limit' => 2])
        ->and($d?->context['position'])->toBe(2)
        // Admitted visitors stay admitted.
        ->and(online($this->filter, 'a'))->toBeNull();
});

it('moves queued visitors up as online visitors leave', function () {
    online($this->filter, 'a');
    $this->clock->advance(100);
    online($this->filter, 'b');
    online($this->filter, 'c');

    // "a" has been idle for longer than the period; "b" and "c" are active.
    $this->clock->advance(201);
    online($this->filter, 'b');

    expect(online($this->filter, 'c'))->toBeNull();
});

it('identifies visitors without a session by IP', function () {
    $filter = new SessionLimitFilter(new InMemoryCounterStore($this->clock), limit: 1);

    expect($filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($filter->inspect(new Visitor('192.0.2.2'))?->action)->toBe(Action::Queue);
});

it('counts an IPv6 /64 without a session as one visitor', function () {
    $filter = new SessionLimitFilter(new InMemoryCounterStore($this->clock), limit: 1);
    $perAddress = new SessionLimitFilter(new InMemoryCounterStore($this->clock), limit: 1, ipv6Prefix: 128);

    expect($filter->inspect(new Visitor('2001:db8:1:2::a')))->toBeNull()
        ->and($filter->inspect(new Visitor('2001:db8:1:2::b')))->toBeNull()
        ->and($filter->inspect(new Visitor('2001:db8:1:3::a'))?->action)->toBe(Action::Queue)
        ->and($perAddress->inspect(new Visitor('2001:db8:1:2::a')))->toBeNull()
        ->and($perAddress->inspect(new Visitor('2001:db8:1:2::b'))?->action)->toBe(Action::Queue);
});

it('rejects a limit or period below one', function (int $limit, int $period) {
    new SessionLimitFilter(new InMemoryCounterStore, $limit, $period);
})->throws(InvalidArgumentException::class)->with([[0, 300], [10, 0]]);

it('rejects an IPv6 prefix outside 1 to 128', function () {
    new SessionLimitFilter(new InMemoryCounterStore, ipv6Prefix: 0);
})->throws(InvalidArgumentException::class);
