<?php

declare(strict_types=1);

use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Events\ExpiredPruned;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryLogRepository;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->logs = new InMemoryLogRepository;
    $this->events = new RecordingDispatcher;
    $this->prune = new PruneExpired($this->rules, $this->logs, $this->clock, $this->events);

    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now->modify('-2 hours'), $now->modify('-1 hour')));
    $this->rules->save(Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $now, $now->modify('+1 hour')));
    $this->rules->save(Rule::deny('192.0.2.3', Reason::ManualBan, $now->modify('-1 year')));

    foreach ([40, 31, 29, 0] as $daysAgo) {
        $this->logs->append(new LogEntry('192.0.2.9', Action::Deny, Reason::IpDenied, $now->modify(sprintf('-%d days', $daysAgo))));
    }
});

it('deletes expired rules and logs older than the retention', function () {
    $pruned = ($this->prune)(30);

    expect($pruned)->toEqual(new ExpiredPruned(1, 2))
        ->and($this->rules->count())->toBe(2)
        ->and($this->logs->count(new LogQuery))->toBe(2)
        ->and($this->events->events)->toEqual([$pruned]);
});

it('keeps every log entry without a retention', function () {
    expect(($this->prune)(null))->toEqual(new ExpiredPruned(1, 0))
        ->and($this->logs->count(new LogQuery))->toBe(4);
});

it('refuses a retention below one day or beyond a hundred years', function (int $days) {
    ($this->prune)($days);
})->throws(InvalidArgumentException::class)->with([0, PruneExpired::MAX_LOG_DAYS + 1, PHP_INT_MAX]);
