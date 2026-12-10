<?php

declare(strict_types=1);

use Shieldon\Core\Actions\AllowIp;
use Shieldon\Core\Actions\RevokeAllow;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Events\AllowRevoked;
use Shieldon\Core\Events\IpAllowed;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\IpRule;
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
    $this->allow = new AllowIp($this->rules, $this->clock, $this->events);
    $this->revoke = new RevokeAllow($this->rules, $this->events);
    $this->firewall = new Firewall(new InspectionPipeline([
        new RuleListRule($this->rules, $this->clock),
        new IpRule(denyAll: true),
    ]));
});

it('allows an address for good, so it skips the later stages', function () {
    expect($this->firewall->inspect(new Visitor('2001:db8::1'))->action)->toBe(Action::Deny);

    $rule = ($this->allow)('2001:DB8::1');

    expect($rule)
        ->ip->toBe('2001:db8::1')
        ->type->toBe(RuleType::Allow)
        ->reason->toBe(Reason::IpAllowed)
        ->expiresAt->toBeNull()
        ->and($this->rules->find('2001:db8::1'))->toEqual($rule)
        ->and($this->firewall->inspect(new Visitor('2001:db8::1'))->action)->toBe(Action::Allow)
        ->and($this->events->events)->toEqual([new IpAllowed($rule)]);
});

it('allows an address for a while', function () {
    $rule = ($this->allow)('192.0.2.1', 600);

    expect($rule->expiresAt)->toEqual($this->clock->now()->modify('+600 seconds'));

    $this->clock->advance(600);

    expect($this->firewall->inspect(new Visitor('192.0.2.1'))->action)->toBe(Action::Deny);
});

it('replaces a ban', function () {
    $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now()));

    ($this->allow)('192.0.2.1');

    expect($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::Allow);
});

it('refuses a bad address or length without storing anything', function (string $ip, ?int $seconds, string $message) {
    expect(fn () => ($this->allow)($ip, $seconds))->toThrow(InvalidArgumentException::class, $message)
        ->and($this->rules->count())->toBe(0)
        ->and($this->events->events)->toBe([]);
})->with([
    ['example.com', null, '"example.com" is not a valid IP address.'],
    ['192.0.2.1', 0, 'An allow must last between 1 and 3153600000 seconds'],
    ['192.0.2.1', AllowIp::MAX_SECONDS + 1, 'leave the duration out for a permanent allow'],
]);

it('revokes an allow, so the address is inspected again', function () {
    $rule = ($this->allow)('192.0.2.1');
    $this->events->events = [];

    expect(($this->revoke)('192.0.2.1'))->toEqual($rule)
        ->and($this->rules->find('192.0.2.1'))->toBeNull()
        ->and($this->firewall->inspect(new Visitor('192.0.2.1'))->action)->toBe(Action::Deny)
        ->and($this->events->events)->toEqual([new AllowRevoked($rule)]);
});

it('leaves a ban alone and reports that there was no allow', function () {
    $ban = Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now());
    $this->rules->save($ban);

    expect(($this->revoke)('192.0.2.1'))->toBeNull()
        ->and(($this->revoke)('192.0.2.2'))->toBeNull()
        ->and($this->rules->find('192.0.2.1'))->toEqual($ban)
        ->and($this->events->events)->toBe([]);
});

it('refuses to revoke for a bad address', function () {
    expect(fn () => ($this->revoke)('nope'))->toThrow(InvalidArgumentException::class, '"nope" is not a valid IP address.');
});
