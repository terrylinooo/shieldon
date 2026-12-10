<?php

declare(strict_types=1);

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Resettable;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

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
