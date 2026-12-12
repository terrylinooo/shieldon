<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeEdge;

beforeEach(function () {
    $this->clock = new FrozenClock(1_765_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->deny = function (string ...$ips): void {
        foreach ($ips as $i => $ip) {
            $this->rules->save(Rule::deny($ip, Reason::ManualBan, $this->clock->now()->modify('-'.($i + 1).' seconds')));
        }
    };
});

it('adds what is missing, removes what should not be there, and keeps the rest', function () {
    ($this->deny)('1.1.1.1', '2.2.2.2', '3.3.3.3');
    $edge = new FakeEdge;
    $edge->seed(['2.2.2.2', '7.7.7.7', '10.0.0.0/8']);

    $result = (new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]))->run()['main'];

    expect($edge->cidrs())->toEqualCanonicalizing(['1.1.1.1/32', '2.2.2.2/32', '3.3.3.3/32'])
        ->and($edge->batches)->toBe([
            ['add' => [], 'remove' => ['7.7.7.7/32', '10.0.0.0/8']],
            ['add' => ['1.1.1.1/32', '3.3.3.3/32'], 'remove' => []],
        ])
        ->and($result->succeeded())->toBeTrue()
        ->and($result->name)->toBe('main')
        ->and($result->provider)->toBe('Fake')
        ->and($result->added)->toBe(2)
        ->and($result->removed)->toBe(2)
        ->and($result->unchanged)->toBe(1)
        ->and($result->summary())->toBe('main (Fake): 2 added, 2 removed, 1 unchanged');
});

it('reports the difference in a dry run and changes nothing', function () {
    ($this->deny)('1.1.1.1', '2.2.2.2', '10.1.1.1');
    $edge = new FakeEdge;
    $edge->seed(['2.2.2.2', '7.7.7.7']);

    $result = (new EdgeSync(new DesiredBlocklist($this->rules, maxEntries: 1), ['main' => $edge]))->run(dryRun: true)['main'];

    expect($edge->batches)->toBe([])
        ->and($edge->cidrs())->toBe(['2.2.2.2/32', '7.7.7.7/32'])
        ->and(array_map(fn (EdgeEntry $e) => $e->cidr, $result->toAdd))->toBe(['1.1.1.1/32'])
        ->and(array_map(fn (EdgeEntry $e) => $e->cidr, $result->toRemove))->toBe(['2.2.2.2/32', '7.7.7.7/32'])
        ->and($result->added)->toBe(0)
        ->and($result->overCap)->toBe(2)
        ->and($result->summary())->toBe('main (Fake): dry run, would add 1 and remove 2, 0 unchanged; at most 2 over the cap');
});

it('applies the difference in batches of the provider\'s size', function () {
    ($this->deny)('1.1.1.1', '1.1.1.2', '1.1.1.3', '1.1.1.4', '1.1.1.5');
    $edge = new FakeEdge(batchSize: 2);
    $edge->seed(['9.9.9.1', '9.9.9.2', '9.9.9.3']);

    $result = (new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]))->run()['main'];

    expect(array_map(fn (array $b) => count($b['add']) + count($b['remove']), $edge->batches))->toBe([2, 1, 2, 2, 1])
        ->and($result->added)->toBe(5)
        ->and($result->removed)->toBe(3);
});

it('removes the items a provider holds twice for one entry, in batches, before anything else', function () {
    ($this->deny)('1.1.1.1', '2.2.2.2');
    $edge = new FakeEdge(batchSize: 2);
    $edge->seed(['1.1.1.1', '7.7.7.7']);
    $edge->duplicates = ['dup-1', 'dup-2', 'dup-3'];
    $sync = new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]);

    $dry = $sync->run(dryRun: true)['main'];

    expect($dry->duplicates)->toBe(3)
        ->and($edge->batches)->toBe([])
        ->and($dry->summary())->toBe('main (Fake): dry run, would add 1 and remove 1, 1 unchanged; 3 duplicate items');

    $result = $sync->run()['main'];

    expect($edge->batches)->toBe([
        ['add' => [], 'remove' => [], 'duplicates' => ['dup-1', 'dup-2']],
        ['add' => [], 'remove' => [], 'duplicates' => ['dup-3']],
        ['add' => [], 'remove' => ['7.7.7.7/32']],
        ['add' => ['2.2.2.2/32'], 'remove' => []],
    ])
        ->and($result->removed)->toBe(4)
        ->and($result->summary())->toBe('main (Fake): 1 added, 4 removed, 1 unchanged; 3 duplicate items')
        ->and($edge->duplicates)->toBe([])
        ->and($sync->run()['main']->summary())->toBe('main (Fake): 0 added, 0 removed, 2 unchanged');
});

it('treats a batch size below one as one', function () {
    ($this->deny)('1.1.1.1', '1.1.1.2');
    $edge = new FakeEdge(batchSize: 0);

    (new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]))->run();

    expect($edge->batches)->toHaveCount(2);
});

it('stops a provider at the failed batch, counts what was applied, and converges on the next run', function () {
    ($this->deny)('1.1.1.1', '1.1.1.2', '1.1.1.3');
    $edge = new FakeEdge(batchSize: 1);
    $edge->seed(['9.9.9.9']);
    $edge->failOnApply = 3;
    $sync = new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]);

    $first = $sync->run()['main'];

    expect($first->succeeded())->toBeFalse()
        ->and($first->removed)->toBe(1)
        ->and($first->added)->toBe(1)
        ->and($first->error)->toBe('RuntimeException')
        ->and($first->summary())->toBe('main (Fake): 1 added, 1 removed, 0 unchanged; failed: RuntimeException');

    $edge->failOnApply = null;
    $second = $sync->run()['main'];

    expect($second->succeeded())->toBeTrue()
        ->and($second->added)->toBe(2)
        ->and($second->unchanged)->toBe(1)
        ->and($edge->cidrs())->toEqualCanonicalizing(['1.1.1.1/32', '1.1.1.2/32', '1.1.1.3/32']);
});

it('reports a provider it cannot read, without its message, and goes on with the others', function () {
    ($this->deny)('1.1.1.1');
    $broken = new FakeEdge;
    $broken->failOnRead = new RuntimeException('read failed at https://secret.example/token');
    $working = new FakeEdge;

    $results = (new EdgeSync(new DesiredBlocklist($this->rules), ['broken' => $broken, 'working' => $working]))->run();

    expect($results['broken']->error)->toBe('RuntimeException')
        ->and($results['broken']->toAdd)->toBe([])
        ->and($results['working']->added)->toBe(1)
        ->and($working->cidrs())->toBe(['1.1.1.1/32']);
});

it('pushes nothing when the bans cannot be read', function () {
    $rules = Mockery::mock(RuleRepository::class);
    $rules->allows('edgeBans')->andThrow(new PDOException('SQLSTATE[HY000] [2002] at db.internal'));
    $edge = new FakeEdge;
    $edge->seed(['1.1.1.1']);

    $result = (new EdgeSync(new DesiredBlocklist($rules), ['main' => $edge]))->run()['main'];

    expect($result->error)->toBe('PDOException')
        ->and($result->provider)->toBe('Fake')
        ->and($edge->cidrs())->toBe(['1.1.1.1/32']);
});

it('quotes its own failures in full', function () {
    ($this->deny)('1.1.1.1');
    $edge = new FakeEdge;
    $edge->failOnRead = EdgeSyncFailed::unreachable('Fake', 'network error');

    $result = (new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]))->run()['main'];

    expect($result->error)->toBe('Fake could not be reached (network error).');
});

it('summarises what was left out', function () {
    ($this->deny)('1.1.1.1', '10.0.0.1', '8.8.8.8');
    $sync = new EdgeSync(new DesiredBlocklist($this->rules, new EdgeSafety(neverBlock: ['8.8.8.8'])), ['main' => new FakeEdge]);

    expect($sync->run()['main']->summary())->toBe('main (Fake): 1 added, 0 removed, 0 unchanged; left out: 1 reserved, 1 never_block')
        ->and($sync->names())->toBe(['main']);
});

it('refuses providers without a name', function (array $edges) {
    new EdgeSync(new DesiredBlocklist(new InMemoryRuleRepository), $edges);
})->with([
    'list' => [[new FakeEdge]],
    'empty' => [['' => new FakeEdge]],
])->throws(InvalidEdgeSetting::class, 'An edge provider\'s name must not be empty or a number.');

it('has a result that succeeded when there was no error', function () {
    expect((new EdgeSyncResult('a', 'A', false))->succeeded())->toBeTrue();
});

it('leaves out temporary bans', function () {
    $this->rules->save(Rule::temporaryDeny('1.1.1.1', Reason::SecondlyLimit, $this->clock->now(), $this->clock->now()->modify('+1 hour')));
    $edge = new FakeEdge;

    (new EdgeSync(new DesiredBlocklist($this->rules), ['main' => $edge]))->run();

    expect($edge->cidrs())->toBe([])
        ->and($this->rules->count(RuleType::TemporaryDeny))->toBe(1);
});
