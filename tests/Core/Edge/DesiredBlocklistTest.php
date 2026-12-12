<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeEdge;
use Shieldon\Tests\Core\Fakes\ReadCountingRules;

beforeEach(function () {
    $this->clock = new FrozenClock(1_765_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->ban = function (string $ip, int $secondsAgo, RuleType $type = RuleType::Deny, ?int $expiresIn = null): void {
        $at = $this->clock->now()->modify("-{$secondsAgo} seconds");
        $expires = $expiresIn === null ? null : $this->clock->now()->modify("+{$expiresIn} seconds");
        $this->rules->save(new Rule($ip, $type, $type === RuleType::Allow ? Reason::IpAllowed : Reason::ManualBan, $at, $expires));
    };
});

function cidrs(array $entries): array
{
    return array_map(fn (EdgeEntry $entry) => $entry->cidr, $entries);
}

it('takes the active permanent bans, most recent first, and never the temporary ones or allows', function () {
    ($this->ban)('1.1.1.1', 30);
    ($this->ban)('2.2.2.2', 10);
    ($this->ban)('3.3.3.3', 20, RuleType::TemporaryDeny, 600);
    ($this->ban)('4.4.4.4', 5, RuleType::Allow);
    ($this->ban)('5.5.5.5', 1, RuleType::Deny, 600);
    ($this->ban)('6.6.6.6', 40, RuleType::Deny, 600);

    $desired = (new DesiredBlocklist($this->rules))->for(new FakeEdge);

    expect(cidrs($desired->entries))->toBe(['5.5.5.5/32', '2.2.2.2/32', '1.1.1.1/32', '6.6.6.6/32'])
        ->and($desired->entries[0]->reason)->toBe(Reason::ManualBan)
        ->and($desired->excluded)->toBe([])
        ->and($desired->overCap)->toBe(0);
});

it('leaves out reserved, never-block, allowed and trusted bot addresses, and counts them', function () {
    foreach (['10.0.0.1', '192.168.1.1', '127.0.0.1', '::1', 'fe80::1', '2001:db8::1', '8.8.8.8', '66.249.66.1', '9.9.9.9', '1.1.1.1', '2606:4700::1111'] as $i => $ip) {
        ($this->ban)($ip, $i + 1);
    }

    $safety = new EdgeSafety(
        neverBlock: ['8.8.8.8', '2606:4700::/32'],
        allowed: ['9.9.9.0/24'],
        isTrustedBot: fn (string $ip) => $ip === '66.249.66.1',
    );
    $desired = (new DesiredBlocklist($this->rules, $safety))->for(new FakeEdge);

    expect(cidrs($desired->entries))->toBe(['1.1.1.1/32'])
        ->and($desired->excluded)->toBe([
            EdgeExclusion::Reserved->value => 6,
            EdgeExclusion::NeverBlock->value => 2,
            EdgeExclusion::TrustedBot->value => 1,
            EdgeExclusion::Allowed->value => 1,
        ]);
});

it('keeps the most recent bans up to the cap and counts the rest', function () {
    foreach (range(1, 7) as $i) {
        ($this->ban)("1.1.1.{$i}", 100 - $i);
    }

    $desired = (new DesiredBlocklist($this->rules, maxEntries: 3))->for(new FakeEdge);

    expect(cidrs($desired->entries))->toBe(['1.1.1.7/32', '1.1.1.6/32', '1.1.1.5/32'])
        ->and($desired->overCap)->toBe(4);
});

it('leaves out bans a stage asked for with an expiry, and puts the manual bans first', function () {
    $automatic = function (string $ip, int $secondsAgo, ?int $expiresIn, Reason $reason = Reason::Honeypot): void {
        $this->rules->save(Rule::deny($ip, $reason, $this->clock->now()->modify("-{$secondsAgo} seconds"), $expiresIn === null ? null : $this->clock->now()->modify("+{$expiresIn} seconds")));
    };
    ($this->ban)('1.1.1.1', 50);
    ($this->ban)('1.1.1.2', 40, RuleType::Deny, 600);
    $automatic('2.2.2.1', 1, 86400);
    $automatic('2.2.2.2', 2, null);
    $automatic('2.2.2.3', 3, null, Reason::SecondlyLimit);
    $automatic('2.2.2.4', 4, 600, Reason::SecondlyLimit);

    $all = (new DesiredBlocklist($this->rules))->for(new FakeEdge);
    $capped = (new DesiredBlocklist($this->rules, maxEntries: 3))->for(new FakeEdge);

    // Newer automatic bans never push the manual ones out.
    expect(cidrs($all->entries))->toBe(['1.1.1.2/32', '1.1.1.1/32', '2.2.2.2/32', '2.2.2.3/32'])
        ->and(cidrs($capped->entries))->toBe(['1.1.1.2/32', '1.1.1.1/32', '2.2.2.2/32'])
        // Of the bans pushed: the expiring automatic ones are never counted.
        ->and($capped->overCap)->toBe(1)
        ->and(DesiredBlocklist::pushes(Rule::deny('2.2.2.1', Reason::Honeypot, $this->clock->now(), $this->clock->now()->modify('+1 day'))))->toBeFalse()
        ->and(DesiredBlocklist::pushes(Rule::deny('2.2.2.1', Reason::Honeypot, $this->clock->now())))->toBeTrue()
        ->and(DesiredBlocklist::pushes(Rule::deny('2.2.2.1', Reason::ManualBan, $this->clock->now(), $this->clock->now()->modify('+1 day'))))->toBeTrue()
        ->and(DesiredBlocklist::pushes(Rule::temporaryDeny('2.2.2.1', Reason::SecondlyLimit, $this->clock->now(), $this->clock->now()->modify('+1 day'))))->toBeFalse();
});

it('reads only the bans it pushes, however many expiring automatic bans there are', function () {
    foreach (range(1, 3 * DesiredBlocklist::PAGE) as $i) {
        $this->rules->save(Rule::deny(long2ip(0x0A000000 + $i), Reason::Honeypot, $this->clock->now(), $this->clock->now()->modify('+1 day')));
    }

    ($this->ban)('1.1.1.1', 5);
    $reads = new ReadCountingRules($this->rules);
    $desired = (new DesiredBlocklist($reads))->for(new FakeEdge);

    expect(cidrs($desired->entries))->toBe(['1.1.1.1/32'])
        ->and($reads->read)->toBe(1)
        ->and($reads->listed)->toBe(0);
});

it('stops at the cap among the manual bans', function () {
    foreach (range(1, 4) as $i) {
        ($this->ban)("1.1.1.{$i}", 100 - $i);
    }

    $this->rules->save(Rule::deny('2.2.2.2', Reason::Honeypot, $this->clock->now()));
    $desired = (new DesiredBlocklist($this->rules, maxEntries: 2))->for(new FakeEdge);

    expect(cidrs($desired->entries))->toBe(['1.1.1.4/32', '1.1.1.3/32'])
        ->and($desired->overCap)->toBe(3);
});

it('reads every page of rules', function () {
    foreach (range(1, DesiredBlocklist::PAGE + 20) as $i) {
        ($this->ban)(long2ip(0x01020000 + $i), $i);
    }

    $desired = (new DesiredBlocklist($this->rules, maxEntries: 10_000))->for(new FakeEdge);

    expect($desired->entries)->toHaveCount(DesiredBlocklist::PAGE + 20)
        ->and($desired->entries[0]->cidr)->toBe('1.2.0.1/32')
        ->and($desired->overCap)->toBe(0);
});

it('takes the bans in the provider\'s form, merging them and checking the widened range again', function () {
    ($this->ban)('2606:4700:10::1', 1);
    ($this->ban)('2606:4700:10::2', 2);
    ($this->ban)('2a00:1450:4001::5', 3);
    ($this->ban)('1.1.1.1', 4);
    ($this->ban)('1.1.1.2', 5);

    // A provider that holds IPv6 bans as /64 and refuses IPv4 1.1.1.2.
    $edge = new FakeEdge(normalize: fn (EdgeEntry $entry) => match (true) {
        $entry->cidr === '1.1.1.2/32' => null,
        $entry->family->value === 'ipv6' => new EdgeEntry($entry->notation().'/64', $entry->reason, $entry->since),
        default => $entry,
    });
    $safety = new EdgeSafety(neverBlock: ['2a00:1450:4001::10']);
    $desired = (new DesiredBlocklist($this->rules, $safety))->for($edge);

    expect(cidrs($desired->entries))->toBe(['2606:4700:10::/64', '1.1.1.1/32'])
        ->and($desired->excluded)->toBe([EdgeExclusion::NeverBlock->value => 1, EdgeExclusion::Unsupported->value => 1]);
});

it('lets a failing repository or safety check through, so nothing is pushed', function () {
    ($this->ban)('1.1.1.1', 1);
    $safety = new EdgeSafety(isTrustedBot: fn () => throw new RuntimeException('store down'));

    (new DesiredBlocklist($this->rules, $safety))->for(new FakeEdge);
})->throws(RuntimeException::class, 'store down');

it('refuses a cap below one', function () {
    try {
        new DesiredBlocklist(Mockery::mock(RuleRepository::class), maxEntries: 0);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe('max_entries')->and($e->getMessage())->toBe('max_entries must be at least 1, 0 given.');

        return;
    }

    throw new LogicException('Not refused.');
});

it('refuses never-block and allowed entries that are not addresses', function (array $neverBlock, array $allowed, string $key, string $message) {
    try {
        new EdgeSafety($neverBlock, $allowed);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key)->and($e->getMessage())->toBe($message);

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'typo' => [['1.2.3'], [], 'never_block', 'Every entry of never_block must be an IP address or CIDR range, "1.2.3" given.'],
    'not a string' => [[], [42], 'allowed', 'Every entry of allowed must be an IP address or CIDR range, int given.'],
]);

it('asks about trusted bots only for single addresses', function () {
    $asked = [];
    $safety = new EdgeSafety(isTrustedBot: function (string $ip) use (&$asked) {
        $asked[] = $ip;

        return false;
    });

    expect($safety->exclusion(new EdgeEntry('8.8.8.0/24')))->toBeNull()
        ->and($safety->exclusion(new EdgeEntry('8.8.8.8')))->toBeNull()
        ->and($safety->exclusion(new EdgeEntry('100.64.0.0/9')))->toBe(EdgeExclusion::Reserved)
        ->and($asked)->toBe(['8.8.8.8']);
});
