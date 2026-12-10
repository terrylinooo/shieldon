<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    // 86400 * 20000: the start of a day, a minute, an hour and a second.
    $this->clock = new FrozenClock(1_728_000_000);
    $this->store = new InMemoryCounterStore($this->clock);
});

function hits(FrequencyFilter $filter, int $times, string $ip = '192.0.2.1'): array
{
    $verdicts = [];

    for ($i = 0; $i < $times; $i++) {
        $verdicts[] = $filter->inspect(new Visitor($ip));
    }

    return $verdicts;
}

it('challenges the request that goes over the per-second limit', function () {
    $verdicts = hits(new FrequencyFilter($this->store, $this->clock, perSecond: 2), 3);

    expect($verdicts[0])->toBeNull()
        ->and($verdicts[1])->toBeNull()
        ->and($verdicts[2]?->action)->toBe(Action::Challenge)
        ->and($verdicts[2]?->reason)->toBe(Reason::SecondlyLimit)
        ->and($verdicts[2]?->context)->toBe(['limit' => 2, 'period' => 1, 'retry_after' => 1]);
});

it('starts a new window when the period rolls over', function () {
    $filter = new FrequencyFilter($this->store, $this->clock, perMinute: 2);
    hits($filter, 2);

    $this->clock->advance(59);
    expect($filter->inspect(new Visitor('192.0.2.1'))?->context['retry_after'])->toBe(1);

    $this->clock->advance(1);
    expect($filter->inspect(new Visitor('192.0.2.1')))->toBeNull();
});

it('uses the reason of the window that tripped', function (string $unit, int $advance, Reason $reason) {
    $limits = ['perSecond' => 100, 'perMinute' => 100, 'perHour' => 100, 'perDay' => 100];
    $limits[$unit] = 2;
    $filter = new FrequencyFilter($this->store, $this->clock, ...$limits);

    for ($i = 0; $i < 2; $i++) {
        expect($filter->inspect(new Visitor('192.0.2.1')))->toBeNull();
        $this->clock->advance($advance);
    }

    expect($filter->inspect(new Visitor('192.0.2.1'))?->reason)->toBe($reason);
})->with([
    'second' => ['perSecond', 0, Reason::SecondlyLimit],
    'minute' => ['perMinute', 1, Reason::MinutelyLimit],
    'hour' => ['perHour', 60, Reason::HourlyLimit],
    'day' => ['perDay', 3600, Reason::DailyLimit],
]);

it('keeps counting every window while a client is over a limit', function () {
    $filter = new FrequencyFilter($this->store, $this->clock, perSecond: 1, perDay: 5);

    for ($i = 0; $i < 4; $i++) {
        hits($filter, 2);
        $this->clock->advance(1);
    }

    // 8 requests today: the day limit trips even though this second is fresh.
    expect($filter->inspect(new Visitor('192.0.2.1'))?->reason)->toBe(Reason::DailyLimit);
});

it('reports the tripped window that blocks the client longest', function () {
    $filter = new FrequencyFilter($this->store, $this->clock, perSecond: 1, perMinute: 100, perDay: 2);
    hits($filter, 2);

    // Ten seconds later, the second request of that second is over both the second and the day limit.
    $this->clock->advance(10);
    hits($filter, 1);
    $verdict = $filter->inspect(new Visitor('192.0.2.1'));

    expect($verdict?->reason)->toBe(Reason::DailyLimit)
        ->and($verdict?->context)->toBe(['limit' => 2, 'period' => 86400, 'retry_after' => 86390]);
});

it('counts each client separately', function () {
    $filter = new FrequencyFilter($this->store, $this->clock, perSecond: 1);

    expect($filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($filter->inspect(new Visitor('192.0.2.2')))->toBeNull()
        ->and($filter->inspect(new Visitor('192.0.2.1')))->not->toBeNull();
});

it('counts an IPv6 /64 as one client by default', function () {
    $filter = new FrequencyFilter($this->store, $this->clock, perSecond: 1);
    $perAddress = new FrequencyFilter(new InMemoryCounterStore($this->clock), $this->clock, perSecond: 1, ipv6Prefix: 128);

    expect($filter->inspect(new Visitor('2001:db8:1:2::a')))->toBeNull()
        ->and($filter->inspect(new Visitor('2001:db8:1:2::b'))?->reason)->toBe(Reason::SecondlyLimit)
        ->and($perAddress->inspect(new Visitor('2001:db8:1:2::a')))->toBeNull()
        ->and($perAddress->inspect(new Visitor('2001:db8:1:2::b')))->toBeNull();
});

it('does nothing when every limit is off', function () {
    expect(hits(new FrequencyFilter($this->store, $this->clock), 100))->each->toBeNull();
});

it('rejects limits below one', function () {
    new FrequencyFilter($this->store, $this->clock, perHour: 0);
})->throws(InvalidArgumentException::class);

it('rejects an IPv6 prefix outside 1 to 128', function (int $prefix) {
    new FrequencyFilter($this->store, $this->clock, perSecond: 1, ipv6Prefix: $prefix);
})->throws(InvalidArgumentException::class)->with([0, 129]);

it('starts every window of the client over when reset', function () {
    $filter = new FrequencyFilter($this->store, $this->clock, perSecond: 2, perMinute: 3);
    hits($filter, 3);
    hits($filter, 1, '192.0.2.2');

    $filter->reset(new Visitor('192.0.2.1'));

    expect(hits($filter, 2))->toBe([null, null])
        ->and(hits($filter, 1)[0]?->action)->toBe(Action::Challenge)
        ->and($this->store->get('shieldon:frequency:1:1728000000:192.0.2.2'))->toBe(1)
        ->and($this->store->get('shieldon:frequency:60:28800000:192.0.2.2'))->toBe(1);
});
