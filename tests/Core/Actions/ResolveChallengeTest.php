<?php

declare(strict_types=1);

use Shieldon\Core\Actions\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Events\CaptchaPassed;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeCaptcha;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->pipeline = new InspectionPipeline([
        new RuleListRule($this->rules, $this->clock),
        new FrequencyFilter(new InMemoryCounterStore($this->clock), $this->clock, perMinute: 2),
    ]);
    $this->firewall = new Firewall($this->pipeline, null, new TemporaryBans($this->rules, $this->clock, 3600));
    $this->events = new RecordingDispatcher;
    $this->resolve = new ResolveChallenge($this->rules, $this->pipeline, $this->events);
    $this->captcha = new FakeCaptcha;
    $this->visitor = new Visitor('192.0.2.1');
});

it('lifts the temporary ban of a visitor who passes, and lets the next request through', function () {
    $verdicts = array_map(fn () => $this->firewall->inspect($this->visitor)->action, range(1, 4));

    expect($verdicts)->toBe([Action::Allow, Action::Allow, Action::Challenge, Action::Challenge])
        ->and($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::TemporaryDeny);

    expect(($this->resolve)($this->visitor, $this->captcha, ['answer' => 'human']))->toBe(ChallengeOutcome::Passed)
        ->and($this->rules->find('192.0.2.1'))->toBeNull()
        // Still inside the minute that tripped: the counts started over.
        ->and($this->firewall->inspect($this->visitor)->action)->toBe(Action::Allow)
        ->and($this->firewall->inspect($this->visitor)->action)->toBe(Action::Allow)
        ->and($this->firewall->inspect($this->visitor)->action)->toBe(Action::Challenge)
        ->and($this->events->events)->toEqual([new CaptchaPassed($this->visitor, true)]);
});

it('keeps the ban when the answer is wrong', function () {
    $now = $this->clock->now();
    $this->rules->save($ban = Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));

    expect(($this->resolve)($this->visitor, $this->captcha, ['answer' => 'bot']))->toBe(ChallengeOutcome::Failed)
        ->and($this->rules->find('192.0.2.1'))->toEqual($ban)
        ->and($this->firewall->inspect($this->visitor)->action)->toBe(Action::Challenge)
        ->and($this->events->events)->toBe([]);
});

it('never lifts a permanent ban, and does not ask the CAPTCHA', function () {
    $this->rules->save($ban = Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now()));

    expect(($this->resolve)($this->visitor, $this->captcha, ['answer' => 'human']))->toBe(ChallengeOutcome::Denied)
        ->and($this->captcha->verified)->toBe(0)
        ->and($this->rules->find('192.0.2.1'))->toEqual($ban);
});

it('resets the counts of a visitor challenged by a filter alone', function () {
    $firewall = new Firewall($this->pipeline);
    array_map(fn () => $firewall->inspect($this->visitor), range(1, 3));

    expect(($this->resolve)($this->visitor, $this->captcha, ['answer' => 'human']))->toBe(ChallengeOutcome::Passed)
        ->and($firewall->inspect($this->visitor)->action)->toBe(Action::Allow)
        ->and($this->events->events)->toEqual([new CaptchaPassed($this->visitor, false)]);
});

it('leaves other visitors alone', function () {
    $now = $this->clock->now();
    $this->rules->save($other = Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $now, $now->modify('+60 seconds')));

    ($this->resolve)($this->visitor, $this->captcha, ['answer' => 'human']);

    expect($this->rules->find('192.0.2.2'))->toEqual($other);
});
