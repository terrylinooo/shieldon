<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;
use Shieldon\Core\Storage\InMemoryRuleRepository;

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->stage = new RuleListRule($this->rules, $this->clock, new Escalation(attempts: 3, within: 5, resetAfter: 1800));
    $this->visitor = new Visitor('192.0.2.1');
});

it('passes a visitor without a rule on', function () {
    expect($this->stage->inspect($this->visitor))->toBeNull();
});

it('allows a visitor with an allow rule', function () {
    $this->rules->save(Rule::allow('192.0.2.1', $this->clock->now()));

    expect($this->stage->inspect($this->visitor))
        ->action->toBe(Action::Allow)
        ->reason->toBe(Reason::IpAllowed);
});

it('denies a banned visitor, with the time left when the ban expires', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $now, $now->modify('+600 seconds')));

    expect($this->stage->inspect($this->visitor))
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::ManualBan)
        ->context->toBe(['retry_after' => 600]);

    $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $now));

    expect($this->stage->inspect($this->visitor)->context)->toBe([]);
});

it('matches the visitor by canonical address', function () {
    $this->rules->save(Rule::deny('2001:db8::1', Reason::ManualBan, $this->clock->now()));

    expect($this->stage->inspect(new Visitor('2001:DB8:0::1'))?->action)->toBe(Action::Deny);
});

it('challenges a temporarily banned visitor for the stored reason', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));
    $this->clock->advance(100);

    expect($this->stage->inspect($this->visitor))
        ->action->toBe(Action::Challenge)
        ->reason->toBe(Reason::MinutelyLimit)
        ->context->toBe(['retry_after' => 3500]);
});

it('ignores an expired rule', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+60 seconds')));
    $this->clock->advance(60);

    expect($this->stage->inspect($this->visitor))->toBeNull();
});

it('escalates a temporary ban to a permanent one after rapid attempts', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));

    expect($this->stage->inspect($this->visitor)?->action)->toBe(Action::Challenge);

    $this->clock->advance(5);
    expect($this->stage->inspect($this->visitor)?->action)->toBe(Action::Challenge);

    $this->clock->advance(5);
    $verdict = $this->stage->inspect($this->visitor);

    expect($verdict)
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::MinutelyLimit)
        ->detail->toBe('rule list, escalated after 3 attempts')
        ->and($this->rules->find('192.0.2.1'))
        ->type->toBe(RuleType::Deny)
        ->expiresAt->toBeNull()
        ->attempts->toBe(0)
        ->lastAttemptAt->toEqual($this->clock->now());

    // A day later the ban still holds; the temporary one would have expired.
    $this->clock->advance(86400);
    expect($this->stage->inspect($this->visitor)?->action)->toBe(Action::Deny);
});

it('does not escalate a visitor who waits between attempts', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));

    for ($i = 0; $i < 10; $i++) {
        $this->clock->advance(6);
        expect($this->stage->inspect($this->visitor)?->action)->toBe(Action::Challenge);
    }

    expect($this->rules->find('192.0.2.1')?->attempts)->toBe(0);
});

it('never escalates without an escalation policy, the default as in 2.x', function () {
    $stage = new RuleListRule($this->rules, $this->clock);
    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));

    for ($i = 0; $i < 20; $i++) {
        expect($stage->inspect($this->visitor)?->action)->toBe(Action::Challenge);
    }

    expect($this->rules->find('192.0.2.1')?->lastAttemptAt)->toBeNull();
});
