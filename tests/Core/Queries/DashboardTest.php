<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Queries\DailyCount;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryLogRepository;
use Shieldon\Core\Storage\InMemoryRuleRepository;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->logs = new InMemoryLogRepository;
    $this->log = function (Action $action, int $secondsAgo): void {
        $this->logs->append(new LogEntry('192.0.2.9', $action, Reason::MinutelyLimit, $this->clock->now()->modify(sprintf('-%d seconds', $secondsAgo))));
    };
});

it('counts the active rules by type', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::allow('192.0.2.1', $now));
    $this->rules->save(Rule::deny('192.0.2.2', Reason::ManualBan, $now));
    $this->rules->save(Rule::deny('192.0.2.3', Reason::ManualBan, $now));
    $this->rules->save(Rule::temporaryDeny('192.0.2.4', Reason::MinutelyLimit, $now->modify('-2 hours'), $now->modify('-1 hour')));
    $this->rules->save(Rule::temporaryDeny('192.0.2.5', Reason::MinutelyLimit, $now, $now->modify('+1 hour')));

    expect((new Dashboard($this->rules, $this->logs, $this->clock))()->rules)
        ->toBe(['allow' => 1, 'deny' => 2, 'temporary_deny' => 1]);
});

it('counts the logs of the last day and the period by action', function () {
    ($this->log)(Action::Deny, 0);
    ($this->log)(Action::Deny, 86_399);
    ($this->log)(Action::Challenge, 86_400);
    ($this->log)(Action::Queue, 3 * 86_400);
    ($this->log)(Action::Deny, 7 * 86_400);

    $stats = (new Dashboard($this->rules, $this->logs, $this->clock))();

    expect($stats->generatedAt)->toEqual($this->clock->now())
        ->and($stats->days)->toBe(7)
        ->and($stats->lastDay)->toBe(['allow' => 0, 'deny' => 2, 'challenge' => 0, 'queue' => 0])
        ->and($stats->period)->toBe(['allow' => 0, 'deny' => 2, 'challenge' => 1, 'queue' => 1]);
});

it('counts the logs of each 24 hours ending with the current second, oldest first', function () {
    ($this->log)(Action::Deny, 0);
    ($this->log)(Action::Deny, 86_401);
    ($this->log)(Action::Challenge, 86_401);
    ($this->log)(Action::Deny, 2 * 86_400 + 5);

    $end = $this->clock->now()->getTimestamp() + 1;
    $daily = (new Dashboard($this->rules, $this->logs, $this->clock, days: 3))()->daily;

    expect($daily)->toEqual([
        new DailyCount($this->clock->now()->setTimestamp($end - 3 * 86_400), 1),
        new DailyCount($this->clock->now()->setTimestamp($end - 2 * 86_400), 2),
        new DailyCount($this->clock->now()->setTimestamp($end - 86_400), 1),
    ]);
});

it('refuses a period it was not made for', function (int $days) {
    expect(fn () => new Dashboard($this->rules, $this->logs, $this->clock, $days))
        ->toThrow(InvalidArgumentException::class, 'The dashboard covers between 1 and 90 days');
})->with([0, 91]);
