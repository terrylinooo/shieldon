<?php

declare(strict_types=1);

use Shieldon\Core\Actions\SyncEdge;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\EdgeSynced;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryEdgeStateRepository;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeEdge;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->clock = new FrozenClock(1_765_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->clock->now()));
    $this->state = new InMemoryEdgeStateRepository;
    $this->events = new RecordingDispatcher;
    $this->edge = new FakeEdge;
    $this->edge->seed(['9.9.9.9']);
});

it('syncs, records each run and dispatches EdgeSynced', function () {
    $this->state->record(new EdgeSyncResult('old', 'Gone', false, held: ['1.1.1.7/32']), $this->clock->now());
    $sync = new SyncEdge(new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $this->edge]), $this->state, $this->clock, $this->events);

    $results = $sync();

    expect($results['main']->added)->toBe(1)
        ->and($results['main']->held)->toBe(['1.1.1.7/32'])
        ->and($this->edge->cidrs())->toBe(['1.1.1.7/32'])
        ->and($this->state->syncs())->toHaveCount(1)
        ->and($this->state->syncs()[0]->name)->toBe('main')
        ->and($this->state->syncs()[0]->syncedAt)->toEqual($this->clock->now())
        ->and($this->state->holders(['1.1.1.7/32']))->toBe(['1.1.1.7/32' => ['main']])
        ->and($this->events->events)->toHaveCount(1)
        ->and($this->events->events[0])->toBeInstanceOf(EdgeSynced::class)
        ->and($this->events->events[0]->results)->toBe($results)
        ->and($this->events->events[0]->dryRun)->toBeFalse()
        ->and($this->events->events[0]->succeeded())->toBeTrue();
});

it('reports providers whose settings could not be built, and records them', function () {
    $sync = new SyncEdge(
        new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $this->edge]),
        $this->state,
        $this->clock,
        $this->events,
        ['aws' => 'aws_region is missing.', 'odd' => 'broken'],
        ['aws' => 'AWS WAF'],
    );

    $results = $sync();

    expect(array_keys($results))->toBe(['aws', 'odd', 'main'])
        ->and($results['aws']->provider)->toBe('AWS WAF')
        ->and($results['aws']->error)->toBe('aws_region is missing.')
        ->and($results['odd']->provider)->toBe('odd')
        ->and(array_map(fn ($record) => $record->name, $this->state->syncs()))->toBe(['aws', 'main', 'odd'])
        ->and($this->events->events[0]->succeeded())->toBeFalse();
});

it('changes and records nothing on a dry run', function () {
    $this->edge->failOnRead = null;
    $sync = new SyncEdge(new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $this->edge]), $this->state, $this->clock);

    $results = $sync(dryRun: true);

    expect($results['main']->dryRun)->toBeTrue()
        ->and(count($results['main']->toAdd))->toBe(1)
        ->and($results['main']->held)->toBe(['9.9.9.9/32'])
        ->and($this->edge->cidrs())->toBe(['9.9.9.9/32'])
        ->and($this->state->syncs())->toBe([]);
});

it('records the entries applied before a failure, and none when the list cannot be read', function () {
    $this->rules->save(Rule::deny('1.1.1.8', Reason::ManualBan, $this->clock->now()));
    $this->edge->failOnApply = 2;
    $broken = new FakeEdge;
    $broken->failOnRead = EdgeSyncFailed::unreachable('Fake');
    $sync = new SyncEdge(new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $this->edge, 'down' => $broken]), $this->state, $this->clock);

    $results = $sync();

    expect($results['main']->succeeded())->toBeFalse()
        ->and($results['main']->held)->toBe([])
        ->and($results['down']->held)->toBeNull()
        ->and($this->state->syncs()[0]->name)->toBe('down')
        ->and($this->state->syncs()[0]->held)->toBeNull()
        ->and($this->state->syncs()[1]->held)->toBe(0);
});
