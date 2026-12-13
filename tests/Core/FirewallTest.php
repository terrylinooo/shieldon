<?php

declare(strict_types=1);

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Resettable;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\InMemoryRuleRepository;

function stage(?Verdict $verdict, ?array &$log = null, string $name = ''): Stage
{
    return new class($verdict, $log, $name) implements Stage
    {
        public function __construct(private ?Verdict $verdict, private ?array &$log, private string $name) {}

        public function inspect(Visitor $visitor): ?Verdict
        {
            $this->log[] = $this->name;

            return $this->verdict;
        }
    };
}

function recordingDispatcher(): EventDispatcherInterface
{
    return new class implements EventDispatcherInterface
    {
        /** @var list<object> */
        public array $events = [];

        public function dispatch(object $event): object
        {
            $this->events[] = $event;

            return $event;
        }
    };
}

it('allows a visitor when no stage objects', function () {
    $verdict = (new Firewall(new InspectionPipeline([stage(null), stage(null)])))
        ->inspect(new Visitor('203.0.113.7'));

    expect($verdict->action)->toBe(Action::Allow);
});

it('stops at the first stage that returns a verdict', function () {
    $log = [];
    $pipeline = new InspectionPipeline([
        stage(null, $log, 'first'),
        stage(Verdict::deny(Reason::IpDenied), $log, 'second'),
        stage(Verdict::allow(), $log, 'third'),
    ]);

    $verdict = $pipeline->inspect(new Visitor('203.0.113.7'));

    expect($verdict->action)->toBe(Action::Deny)
        ->and($verdict->reason)->toBe(Reason::IpDenied)
        ->and($log)->toBe(['first', 'second']);
});

it('lets an allowlist stage short-circuit later stages', function () {
    $log = [];
    $pipeline = new InspectionPipeline([
        stage(Verdict::allow(Reason::IpAllowed), $log, 'allowlist'),
        stage(Verdict::deny(Reason::SecondlyLimit), $log, 'rate'),
    ]);

    expect($pipeline->inspect(new Visitor('203.0.113.7'))->reason)->toBe(Reason::IpAllowed)
        ->and($log)->toBe(['allowlist']);
});

it('dispatches VisitorBlocked only for blocking verdicts', function () {
    $events = recordingDispatcher();
    $visitor = new Visitor('203.0.113.7');

    (new Firewall(new InspectionPipeline([stage(null)]), $events))->inspect($visitor);
    expect($events->events)->toBeEmpty();

    (new Firewall(new InspectionPipeline([stage(Verdict::queue())]), $events))->inspect($visitor);
    expect($events->events)->toHaveCount(1)
        ->and($events->events[0])->toBeInstanceOf(VisitorBlocked::class)
        ->and($events->events[0]->visitor)->toBe($visitor);
});

it('resets only the stages that keep counts', function () {
    $resettable = new class implements Resettable, Stage
    {
        /** @var list<string> */
        public array $reset = [];

        public function inspect(Visitor $visitor): ?Verdict
        {
            return null;
        }

        public function reset(Visitor $visitor): void
        {
            $this->reset[] = $visitor->ip;
        }
    };

    (new InspectionPipeline([stage(null), $resettable]))->reset(new Visitor('203.0.113.7'));

    expect($resettable->reset)->toBe(['203.0.113.7']);
});

it('shows visitors only the whitelisted context keys', function () {
    $verdict = Verdict::challenge(Reason::MinutelyLimit, 'internal note', [
        'limit' => 60,
        'period' => 60,
        'retry_after' => 42,
        RuleListRule::STORED_RULE => 'temporary_deny',
    ]);

    expect($verdict->visibleContext())->toBe(['retry_after' => 42])
        ->and(Verdict::queue(context: ['position' => 3, 'limit' => 10])->visibleContext())->toBe(['position' => 3]);
});

it('returns and dispatches the verdict with the temporary ban\'s length', function () {
    $clock = new FrozenClock(1_700_000_000);
    $events = recordingDispatcher();
    $firewall = new Firewall(
        new InspectionPipeline([stage(Verdict::challenge(Reason::MinutelyLimit, null, ['retry_after' => 40]))]),
        $events,
        new TemporaryBans(new InMemoryRuleRepository($clock), $clock, 3600),
    );

    $verdict = $firewall->inspect(new Visitor('203.0.113.7'));

    expect($verdict->visibleContext())->toBe(['retry_after' => 3600])
        ->and($events->events[1]->verdict)->toBe($verdict);
});

it('announces a new temporary ban, then the blocked visitor, with the time of the request', function () {
    $clock = new FrozenClock(1_700_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $events = recordingDispatcher();
    $visitor = new Visitor('203.0.113.7');
    $firewall = new Firewall(
        new InspectionPipeline([new RuleListRule($rules, $clock), stage(Verdict::challenge(Reason::MinutelyLimit))]),
        $events,
        new TemporaryBans($rules, $clock, 600),
        $clock,
    );

    $firewall->inspect($visitor);

    expect($events->events)->toHaveCount(2)
        ->and($events->events[0])->toBeInstanceOf(IpBanned::class)
        ->and($events->events[0]->manual)->toBeFalse()
        ->and($events->events[0]->rule)->toEqual($rules->find('203.0.113.7'))
        ->and($events->events[1])->toBeInstanceOf(VisitorBlocked::class)
        ->and($events->events[1]->verdict->context['retry_after'])->toBe(600)
        ->and($events->events[1]->occurredAt)->toEqual($clock->now());

    // The stored ban challenges the next request; no second ban is announced.
    $firewall->inspect($visitor);

    expect($events->events)->toHaveCount(3)
        ->and($events->events[2])->toBeInstanceOf(VisitorBlocked::class);
});

it('announces a ban that escalated', function () {
    $clock = new FrozenClock(1_700_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $events = recordingDispatcher();
    $visitor = new Visitor('203.0.113.7');
    $now = $clock->now();
    $rules->save(Rule::temporaryDeny('203.0.113.7', Reason::HourlyLimit, $now, $now->modify('+600 seconds')));
    $firewall = new Firewall(
        new InspectionPipeline([new RuleListRule($rules, $clock, new Escalation(attempts: 2))]),
        $events,
        null,
        $clock,
    );

    $firewall->inspect($visitor);
    $clock->advance(1);
    $verdict = $firewall->inspect($visitor);

    $escalated = array_values(array_filter($events->events, fn (object $e) => $e instanceof BanEscalated));

    expect($verdict->action)->toBe(Action::Deny)
        ->and($escalated)->toHaveCount(1)
        ->and($escalated[0]->visitor)->toBe($visitor)
        ->and($escalated[0]->reason)->toBe(Reason::HourlyLimit)
        ->and($escalated[0]->attempts)->toBe(2)
        ->and($escalated[0]->occurredAt)->toEqual($clock->now())
        ->and($verdict->visibleContext())->toBe([]);
});

it('takes a second look with one stage alone at an undecided verdict, stored and dispatched as the pipeline\'s is', function () {
    $log = [];
    $events = recordingDispatcher();
    $firewall = new Firewall(new InspectionPipeline([stage(null, $log, 'pipeline')]), $events);
    $visitor = new Visitor('203.0.113.7');
    $previous = $firewall->inspect($visitor);

    expect($previous->undecided)->toBeTrue()
        ->and($firewall->inspectWith(stage(null, $log, 'again'), $visitor, $previous)->undecided)->toBeTrue()
        ->and($events->events)->toBeEmpty();

    $verdict = $firewall->inspectWith(stage(Verdict::deny(Reason::ScanProbe), $log, 'again'), $visitor, $previous);

    expect($verdict->reason)->toBe(Reason::ScanProbe)
        ->and($log)->toBe(['pipeline', 'again', 'again'])
        ->and($events->events)->toHaveCount(1)
        ->and($events->events[0])->toBeInstanceOf(VisitorBlocked::class);
});

it('never overrides a verdict a stage gave, an allow without a reason included', function (Verdict $previous) {
    $log = [];
    $events = recordingDispatcher();
    $firewall = new Firewall(new InspectionPipeline([]), $events);

    expect($firewall->inspectWith(stage(Verdict::deny(Reason::ScanProbe), $log, 'again'), new Visitor('203.0.113.7'), $previous))->toBe($previous)
        ->and($log)->toBe([])
        ->and($events->events)->toBeEmpty();
})->with([
    'an allow without a reason' => [Verdict::allow()],
    'an allow list' => [Verdict::allow(Reason::IpAllowed)],
    'a deny' => [Verdict::deny(Reason::IpDenied)],
]);

it('tells the pipeline\'s undecided allow from a stage\'s', function () {
    expect((new InspectionPipeline([stage(null)]))->inspect(new Visitor('203.0.113.7'))->undecided)->toBeTrue()
        ->and((new InspectionPipeline([stage(Verdict::allow())]))->inspect(new Visitor('203.0.113.7'))->undecided)->toBeFalse()
        ->and(Verdict::undecided()->withContext(['x' => 1])->undecided)->toBeTrue();
});
