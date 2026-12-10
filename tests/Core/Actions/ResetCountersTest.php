<?php

declare(strict_types=1);

use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Events\CountersReset;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

it('starts the counts of an address over, sessions included, and leaves other addresses alone', function () {
    $clock = new FrozenClock(1_728_000_000);
    $counters = new InMemoryCounterStore($clock);
    $pipeline = new InspectionPipeline([
        new MultiSessionFilter($counters, limit: 1),
        new FrequencyFilter($counters, $clock, perMinute: 2),
    ]);
    $firewall = new Firewall($pipeline);
    $events = new RecordingDispatcher;
    $visit = fn (string $ip, string $session = 's1') => $firewall->inspect(new Visitor($ip, sessionId: $session))->action;

    array_map(fn () => $visit('192.0.2.1'), range(1, 3));
    array_map(fn () => $visit('192.0.2.2'), range(1, 3));

    expect($visit('192.0.2.1', 's2'))->toBe(Action::Challenge);

    (new ResetCounters($pipeline, $events))('192.0.2.1');

    expect($visit('192.0.2.1', 's2'))->toBe(Action::Allow)
        ->and($visit('192.0.2.2'))->toBe(Action::Challenge)
        ->and($events->events)->toEqual([new CountersReset('192.0.2.1')]);
});

it('refuses an invalid address', function () {
    (new ResetCounters(new InspectionPipeline))('example.com');
})->throws(InvalidArgumentException::class);
