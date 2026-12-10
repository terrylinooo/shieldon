<?php

declare(strict_types=1);

use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\IpUnbanned;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->events = new RecordingDispatcher;
    $this->ban = new BanIp($this->rules, $this->clock, $this->events);
    $this->unban = new UnbanIp($this->rules, $this->events);
    $this->firewall = new Firewall(new InspectionPipeline([new RuleListRule($this->rules, $this->clock)]));
});

it('bans an address for good, so the firewall refuses it', function () {
    $rule = ($this->ban)('2001:DB8::1');

    expect($rule)
        ->ip->toBe('2001:db8::1')
        ->type->toBe(RuleType::Deny)
        ->reason->toBe(Reason::ManualBan)
        ->expiresAt->toBeNull()
        ->and($this->rules->find('2001:db8::1'))->toEqual($rule)
        ->and($this->firewall->inspect(new Visitor('2001:db8::1'))->action)->toBe(Action::Deny)
        ->and($this->events->events)->toEqual([new IpBanned($rule, true)]);
});

it('bans an address for a while', function () {
    $rule = ($this->ban)('192.0.2.1', 600);

    expect($rule->expiresAt)->toEqual($this->clock->now()->modify('+600 seconds'));

    $this->clock->advance(600);

    expect($this->firewall->inspect(new Visitor('192.0.2.1'))->action)->toBe(Action::Allow);
});

it('replaces an allow rule', function () {
    $this->rules->save(Rule::allow('192.0.2.1', $this->clock->now()));

    ($this->ban)('192.0.2.1');

    expect($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::Deny);
});

it('refuses an invalid address or length', function (string $ip, ?int $seconds) {
    ($this->ban)($ip, $seconds);
})->throws(InvalidArgumentException::class)->with([
    ['not-an-ip', null],
    ['192.0.2.0/24', null],
    ['192.0.2.1', 0],
    ['192.0.2.1', BanIp::MAX_SECONDS + 1],
    ['192.0.2.1', PHP_INT_MAX],
]);

it('lifts a manual or automatic ban', function (string $type) {
    $now = $this->clock->now();
    $ban = $type === 'temporary'
        ? Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+60 seconds'))
        : Rule::deny('192.0.2.1', Reason::ManualBan, $now);
    $this->rules->save($ban);

    expect(($this->unban)('192.0.2.1'))->toEqual($ban)
        ->and($this->rules->find('192.0.2.1'))->toBeNull()
        ->and($this->firewall->inspect(new Visitor('192.0.2.1'))->action)->toBe(Action::Allow)
        ->and($this->events->events)->toEqual([new IpUnbanned($ban)]);
})->with(['temporary', 'permanent']);

it('leaves an allow rule and an address without a ban alone', function () {
    $this->rules->save($allow = Rule::allow('192.0.2.1', $this->clock->now()));

    expect(($this->unban)('192.0.2.1'))->toBeNull()
        ->and(($this->unban)('192.0.2.2'))->toBeNull()
        ->and($this->rules->find('192.0.2.1'))->toEqual($allow)
        ->and($this->events->events)->toBe([]);
});

it('finds the ban under any spelling of the address', function () {
    ($this->ban)('2001:db8::1');

    expect(($this->unban)('2001:0DB8:0:0::1'))->not->toBeNull();
});

it('refuses an invalid address to unban', function () {
    ($this->unban)('nope');
})->throws(InvalidArgumentException::class);
