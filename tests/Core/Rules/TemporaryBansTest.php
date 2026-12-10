<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Core\Storage\InMemoryRuleRepository;

/**
 * What Firewall does with a verdict: ban(), then announce() a new ban.
 */
function banAndAnnounce(TemporaryBans $bans, Visitor $visitor, Verdict $verdict): Verdict
{
    $ban = $bans->ban($visitor, $verdict);

    return $ban === null ? $verdict : $bans->announce($verdict, $ban);
}

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->bans = new TemporaryBans($this->rules, $this->clock, 600);
    $this->visitor = new Visitor('192.0.2.1');
});

it('bans a challenged visitor for the reason they were challenged', function () {
    banAndAnnounce($this->bans, $this->visitor, Verdict::challenge(Reason::HourlyLimit));

    expect($this->rules->find('192.0.2.1'))->toEqual(
        Rule::temporaryDeny('192.0.2.1', Reason::HourlyLimit, $this->clock->now(), $this->clock->now()->modify('+600 seconds')),
    );
});

it('tells the visitor the ban lasts longer than the window that tripped', function () {
    $verdict = banAndAnnounce($this->bans, $this->visitor, Verdict::challenge(Reason::MinutelyLimit, 'per minute', ['limit' => 60, 'retry_after' => 40]));

    expect($verdict)
        ->action->toBe(Action::Challenge)
        ->reason->toBe(Reason::MinutelyLimit)
        ->detail->toBe('per minute')
        ->context->toBe(['retry_after' => 600, 'limit' => 60]);
});

it('keeps a window that outlasts the ban', function () {
    $verdict = banAndAnnounce($this->bans, $this->visitor, Verdict::challenge(Reason::DailyLimit, null, ['retry_after' => 80_000]));

    expect($verdict->context['retry_after'])->toBe(80_000);
});

it('ignores verdicts that are not challenges', function (Verdict $verdict) {
    expect(banAndAnnounce($this->bans, $this->visitor, $verdict))->toBe($verdict)
        ->and($this->rules->count())->toBe(0);
})->with([
    'allow' => fn () => Verdict::allow(),
    'deny' => fn () => Verdict::deny(Reason::IpDenied),
    'queue' => fn () => Verdict::queue(),
]);

it('keeps a rule the visitor already has', function () {
    $now = $this->clock->now();
    $this->rules->save($existing = new Rule('192.0.2.1', RuleType::TemporaryDeny, Reason::MinutelyLimit, $now, $now->modify('+60 seconds'), 4));
    $this->clock->advance(10);

    $verdict = Verdict::challenge(Reason::HourlyLimit, null, ['retry_after' => 30]);

    expect(banAndAnnounce($this->bans, $this->visitor, $verdict))->toBe($verdict)
        ->and($this->rules->find('192.0.2.1'))->toEqual($existing);
});

it('does not look the visitor up again when a stored rule challenged them', function () {
    $rules = Mockery::mock(RuleRepository::class);
    $rules->shouldNotReceive('find', 'save');
    $bans = new TemporaryBans($rules, $this->clock, 600);

    banAndAnnounce($bans, $this->visitor, Verdict::challenge(Reason::MinutelyLimit, 'rule list', [RuleListRule::STORED_RULE => RuleType::TemporaryDeny->value]));
});

it('replaces an expired rule', function () {
    $now = $this->clock->now();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+60 seconds')));
    $this->clock->advance(60);

    banAndAnnounce($this->bans, $this->visitor, Verdict::challenge(Reason::HourlyLimit));

    expect($this->rules->find('192.0.2.1')?->reason)->toBe(Reason::HourlyLimit);
});

it('rejects a ban shorter than a second', function () {
    new TemporaryBans($this->rules, $this->clock, 0);
})->throws(InvalidArgumentException::class);

it('keeps a visitor who tripped a filter challenged, then bans them for good when they hammer on', function () {
    $firewall = new Firewall(new InspectionPipeline([
        new RuleListRule($this->rules, $this->clock, new Escalation(attempts: 10, within: 5, resetAfter: 1800)),
        new FrequencyFilter(new InMemoryCounterStore($this->clock), $this->clock, perSecond: 2),
    ]), temporaryBans: $this->bans);

    expect($firewall->inspect($this->visitor)->action)->toBe(Action::Allow)
        ->and($firewall->inspect($this->visitor)->action)->toBe(Action::Allow)
        ->and($firewall->inspect($this->visitor))
        ->action->toBe(Action::Challenge)
        ->context->retry_after->toBe(600)
        ->and($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::TemporaryDeny);

    // The second window has closed, but the ban keeps the challenge.
    $this->clock->advance(1);
    expect($firewall->inspect($this->visitor))
        ->reason->toBe(Reason::SecondlyLimit)
        ->context->retry_after->toBe(599);

    for ($i = 2; $i < 10; $i++) {
        expect($firewall->inspect($this->visitor)->action)->toBe(Action::Challenge);
    }

    expect($firewall->inspect($this->visitor))
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::SecondlyLimit)
        ->and($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::Deny);
});
