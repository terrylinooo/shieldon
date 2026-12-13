<?php

declare(strict_types=1);

use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Firewall;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\RequestedBans;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $this->rules = new InMemoryRuleRepository($this->clock);
    $this->bans = new RequestedBans($this->rules, $this->clock);
    $this->visitor = new Visitor('192.0.2.1');
});

it('bans a visitor for as long as the verdict asks', function () {
    $verdict = Verdict::deny(Reason::Honeypot, '/a/b', ['limit' => 3], BanRequest::for(600));
    $ban = $this->bans->ban($this->visitor, $verdict);
    $announced = $this->bans->announce($verdict, $ban);

    expect($ban)->toEqual(Rule::deny('192.0.2.1', Reason::Honeypot, $this->clock->now(), $this->clock->now()->modify('+600 seconds')))
        ->and($this->rules->find('192.0.2.1'))->toEqual($ban)
        ->and($announced->context)->toBe(['retry_after' => 600, 'limit' => 3])
        ->and($announced->ban)->toBe($verdict->ban);
});

it('bans for good when the verdict asks for no time', function () {
    $ban = $this->bans->ban($this->visitor, Verdict::deny(Reason::Honeypot, ban: BanRequest::forGood()));

    expect($ban?->type)->toBe(RuleType::Deny)
        ->and($ban?->expiresAt)->toBeNull()
        // No retry_after for a ban that never ends.
        ->and($this->bans->announce(Verdict::deny(Reason::Honeypot), $ban)->context)->toBe([]);
});

it('bans for a hundred years at most', function () {
    $ban = $this->bans->ban($this->visitor, Verdict::deny(Reason::Honeypot, ban: BanRequest::for(BanIp::MAX_SECONDS)));

    expect($ban?->expiresAt?->getTimestamp())->toBe(1_700_000_000 + BanIp::MAX_SECONDS);
});

it('denies but never bans an internal address, where a proxy sits', function (string $ip) {
    expect($this->bans->ban(new Visitor($ip), Verdict::deny(Reason::Honeypot, ban: BanRequest::forGood())))->toBeNull()
        ->and($this->rules->count())->toBe(0)
        ->and($this->bans->isInternal($ip))->toBeTrue();
})->with(['127.0.0.1', '10.1.2.3', '172.20.0.5', '192.168.1.1', '100.64.0.9', '169.254.1.1', '::1', 'fd00::5', 'fe80::1']);

it('bans a public address', function (string $ip) {
    expect($this->bans->isInternal($ip))->toBeFalse()
        ->and($this->bans->ban(new Visitor($ip), Verdict::deny(Reason::Honeypot, ban: BanRequest::for(60))))->not->toBeNull();
})->with(['8.8.8.8', '172.32.0.1', '2001:4860::1', '203.0.113.7']);

it('bans nobody for a verdict that does not ask', function (Verdict $verdict) {
    expect($this->bans->ban($this->visitor, $verdict))->toBeNull()
        ->and($this->rules->count())->toBe(0);
})->with([
    'a plain deny' => fn () => Verdict::deny(Reason::IpDenied),
    'a challenge' => fn () => Verdict::challenge(Reason::Honeypot, null, ['ban_seconds' => 60]),
    'an allow' => fn () => Verdict::allow(Reason::IpAllowed),
    // A context key is information, never a request.
    'ban_seconds in the context' => fn () => Verdict::deny(Reason::Honeypot, null, ['ban_seconds' => 60]),
    'a stored rule' => fn () => Verdict::deny(Reason::ManualBan, null, [RuleListRule::STORED_RULE => 'deny'], BanRequest::for(60)),
    // Only an administrator bans manually: a stage giving that reason would be pushed to the edge first.
    'a stage giving the manual ban\'s reason' => fn () => Verdict::deny(Reason::ManualBan, ban: BanRequest::for(60)),
]);

it('says whether it would store the ban, for the dry run', function () {
    $verdict = Verdict::deny(Reason::Honeypot, ban: BanRequest::for(60));

    expect($this->bans->asks($this->visitor, $verdict))->toBeTrue()
        ->and($this->bans->asks(new Visitor('10.0.0.7'), $verdict))->toBeFalse()
        ->and($this->bans->asks($this->visitor, Verdict::deny(Reason::Honeypot)))->toBeFalse()
        ->and($this->rules->count())->toBe(0);
});

it('refuses to attach a ban to a verdict other than a deny', function () {
    $verdict = (new ReflectionClass(Verdict::class))->newInstanceWithoutConstructor();

    expect(fn () => (new ReflectionMethod(Verdict::class, '__construct'))->invoke($verdict, Action::Challenge, Reason::Honeypot, null, [], BanRequest::for(60)))
        ->toThrow(LogicException::class, 'Only a deny verdict asks for a ban, not challenge.');
});

it('keeps an allow, or a ban that lasts at least as long', function (Rule $existing) {
    $this->rules->save($existing);

    expect($this->bans->ban($this->visitor, Verdict::deny(Reason::Honeypot, ban: BanRequest::for(600))))->toBeNull()
        ->and($this->rules->find('192.0.2.1'))->toEqual($existing);
})->with([
    'an allow' => fn () => Rule::allow('192.0.2.1', $this->clock->now()),
    'a ban for good' => fn () => Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now()),
    'a longer ban' => fn () => Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now(), $this->clock->now()->modify('+601 seconds')),
    'as long a ban' => fn () => Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now(), $this->clock->now()->modify('+600 seconds')),
    // Its reason, the audit trail and its place at the edge stay.
    'a shorter manual ban' => fn () => Rule::deny('192.0.2.1', Reason::ManualBan, $this->clock->now(), $this->clock->now()->modify('+60 seconds')),
]);

it('replaces a temporary ban, or a shorter one', function (Rule $existing, int $seconds) {
    $this->rules->save($existing);
    $ban = $this->bans->ban($this->visitor, Verdict::deny(Reason::Honeypot, ban: $seconds === 0 ? BanRequest::forGood() : BanRequest::for($seconds)));

    expect($ban?->reason)->toBe(Reason::Honeypot)
        ->and($this->rules->find('192.0.2.1'))->toEqual($ban);
})->with([
    'a temporary ban, which a CAPTCHA lifts' => [fn () => Rule::temporaryDeny('192.0.2.1', Reason::HourlyLimit, $this->clock->now(), $this->clock->now()->modify('+7200 seconds')), 600],
    'a shorter automatic ban' => [fn () => Rule::deny('192.0.2.1', Reason::Honeypot, $this->clock->now(), $this->clock->now()->modify('+60 seconds')), 600],
    'an expiring automatic ban by one for good' => [fn () => Rule::deny('192.0.2.1', Reason::SecondlyLimit, $this->clock->now(), $this->clock->now()->modify('+9999 seconds')), 0],
]);

describe('a ban that waits for several requests', function () {
    beforeEach(function () {
        $this->counters = new InMemoryCounterStore($this->clock);
        $this->bans = new RequestedBans($this->rules, $this->clock, $this->counters);
        $this->verdict = Verdict::deny(Reason::ScanProbe, '/.env', ban: BanRequest::for(3600)->waitingFor(3, 600));
    });

    it('is stored at the third request of a window, each denied all the same', function () {
        expect($this->bans->ban($this->visitor, $this->verdict))->toBeNull()
            ->and($this->bans->ban($this->visitor, $this->verdict))->toBeNull()
            ->and($this->rules->count())->toBe(0)
            ->and($this->bans->ban($this->visitor, $this->verdict)?->reason)->toBe(Reason::ScanProbe)
            ->and($this->rules->find('192.0.2.1')?->expiresAt?->getTimestamp())->toBe(1_700_000_000 + 3600);
    });

    it('counts each address and each reason apart', function () {
        $other = new Visitor('192.0.2.2');
        $honeypot = Verdict::deny(Reason::Honeypot, ban: BanRequest::for(3600)->waitingFor(3, 600));

        $this->bans->ban($this->visitor, $this->verdict);
        $this->bans->ban($this->visitor, $this->verdict);
        $this->bans->ban($this->visitor, $honeypot);
        $this->bans->ban($other, $this->verdict);
        $this->bans->ban($other, $honeypot);

        expect($this->rules->count())->toBe(0)
            ->and($this->bans->ban($this->visitor, $this->verdict))->not->toBeNull()
            ->and($this->rules->find('192.0.2.2'))->toBeNull();
    });

    it('adds up the window before, and starts again two windows on', function () {
        // The windows are aligned to the epoch: 1_700_000_000 is 200 seconds into one of 600.
        $this->bans->ban($this->visitor, $this->verdict);
        $this->bans->ban($this->visitor, $this->verdict);
        $this->clock->advance(400);

        expect($this->bans->ban($this->visitor, $this->verdict)?->reason)->toBe(Reason::ScanProbe)
            ->and($this->counters->get('shieldon:ban_after:scan_probe:600:2833334:192.0.2.1'))->toBe(1);

        $other = new Visitor('192.0.2.9');
        $this->bans->ban($other, $this->verdict);
        $this->bans->ban($other, $this->verdict);
        $this->clock->advance(1200);

        expect($this->bans->ban($other, $this->verdict))->toBeNull();
    });

    it('asks each address once a window, so requests arriving together store one ban', function () {
        foreach (range(1, 3) as $ignored) {
            $this->bans->ban($this->visitor, $this->verdict);
        }

        // Lifted by hand: the address is not banned again in this window.
        $this->rules->delete('192.0.2.1');

        expect($this->bans->ban($this->visitor, $this->verdict))->toBeNull()
            ->and($this->rules->count())->toBe(0);
    });

    it('counts an IPv6 network as one client, banning each address of it past the count', function () {
        $address = static fn (int $n): Visitor => new Visitor('2001:db8:1:2::'.$n);

        expect($this->bans->ban($address(1), $this->verdict))->toBeNull()
            ->and($this->bans->ban($address(2), $this->verdict))->toBeNull()
            ->and($this->bans->ban($address(3), $this->verdict)?->ip)->toBe('2001:db8:1:2::3')
            ->and($this->bans->ban($address(4), $this->verdict)?->ip)->toBe('2001:db8:1:2::4')
            // Another /64 counts apart.
            ->and($this->bans->ban(new Visitor('2001:db8:1:3::1'), $this->verdict))->toBeNull();

        $narrow = new RequestedBans($this->rules, $this->clock, new InMemoryCounterStore($this->clock), ipv6Prefix: 128);

        foreach (range(5, 7) as $n) {
            expect($narrow->ban($address($n), $this->verdict))->toBeNull();
        }
    });

    it('counts nothing for an internal address, or a verdict that asks for no ban', function () {
        $this->bans->ban(new Visitor('10.0.0.7'), $this->verdict);
        $this->bans->ban($this->visitor, Verdict::deny(Reason::ScanProbe));

        expect($this->counters->get('shieldon:ban_after:scan_probe:600:2833333:10.0.0.7'))->toBe(0)
            ->and($this->counters->get('shieldon:ban_after:scan_probe:600:2833333:192.0.2.1'))->toBe(0);
    });

    it('is stored at the first request without a counter store', function () {
        $bans = new RequestedBans($this->rules, $this->clock);

        expect($bans->ban($this->visitor, $this->verdict)?->reason)->toBe(Reason::ScanProbe);
    });

    it('counts nothing for a ban at the first request', function () {
        expect($this->bans->ban($this->visitor, Verdict::deny(Reason::ScanProbe, ban: BanRequest::for(60))))->not->toBeNull()
            ->and($this->counters->get('shieldon:ban_after:scan_probe:600:2833333:192.0.2.1'))->toBe(0);
    });
});

describe('through the firewall', function () {
    beforeEach(function () {
        $this->events = new RecordingDispatcher;
        $traps = new TrapSet([new Trap('/checkout/paypal/capture/b81d04f6a2', 'paypal', 'checkoutPaypalCapture')], new DateTimeImmutable('2026-12-13T08:00:00Z'));
        $this->firewall = static fn (RecordingDispatcher $events, InMemoryRuleRepository $rules, FrozenClock $clock, ?RequestedBans $bans): Firewall => new Firewall(
            new InspectionPipeline([new IpRule(allow: ['198.51.100.0/24']), new RuleListRule($rules, $clock), new HoneypotRule($traps, 3600, TrustedBot::defaults())]),
            $events,
            clock: $clock,
            requestedBans: $bans,
        );
        $this->trap = static fn (string $ip, string $userAgent = 'curl/8.5'): Visitor => new Visitor($ip, $userAgent, path: '/checkout/paypal/capture/b81d04f6a2');
    });

    it('bans a client that requests a trap, announces it and denies it from then on', function () {
        $firewall = ($this->firewall)($this->events, $this->rules, $this->clock, $this->bans);
        $verdict = $firewall->inspect(($this->trap)('203.0.113.7'));

        expect($verdict)
            ->action->toBe(Action::Deny)
            ->reason->toBe(Reason::Honeypot)
            ->and($verdict->visibleContext())->toBe(['retry_after' => 3600])
            ->and($this->rules->find('203.0.113.7')?->reason)->toBe(Reason::Honeypot)
            ->and(array_map(get_class(...), $this->events->events))->toBe([IpBanned::class, VisitorBlocked::class])
            ->and($this->events->events[0]->manual)->toBeFalse()
            ->and(AlertKind::fromEvent($this->events->events[0]))->toBe(AlertKind::HoneypotBan);

        // Any page now: the stored ban denies it, and stores nothing more.
        $this->clock->advance(60);
        $next = $firewall->inspect(new Visitor('203.0.113.7', path: '/'));

        expect($next)
            ->action->toBe(Action::Deny)
            ->reason->toBe(Reason::Honeypot)
            ->and($next->visibleContext())->toBe(['retry_after' => 3540])
            ->and(array_map(get_class(...), $this->events->events))->toBe([IpBanned::class, VisitorBlocked::class, VisitorBlocked::class]);
    });

    it('lets an allowed address through a trap, banning nothing', function () {
        $firewall = ($this->firewall)($this->events, $this->rules, $this->clock, $this->bans);
        $this->rules->save(Rule::allow('203.0.113.8', $this->clock->now()));

        expect($firewall->inspect(($this->trap)('198.51.100.20'))->isAllowed())->toBeTrue()
            ->and($firewall->inspect(($this->trap)('203.0.113.8'))->isAllowed())->toBeTrue()
            ->and($this->rules->count())->toBe(1)
            ->and($this->events->events)->toBe([]);
    });

    it('bans a claimed crawler on a trap for 10 minutes', function () {
        $firewall = ($this->firewall)($this->events, $this->rules, $this->clock, $this->bans);
        $verdict = $firewall->inspect(($this->trap)('66.249.66.1', 'Mozilla/5.0 (compatible; Googlebot/2.1)'));

        expect($verdict->action)->toBe(Action::Deny)
            ->and($verdict->visibleContext())->toBe(['retry_after' => 600])
            ->and($this->rules->find('66.249.66.1')?->expiresAt?->getTimestamp())->toBe(1_700_000_600);
    });

    it('denies an image another site embeds without banning its visitor', function () {
        $firewall = ($this->firewall)($this->events, $this->rules, $this->clock, $this->bans);
        $visitor = new Visitor('203.0.113.7', 'Mozilla/5.0', ['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'image'], path: '/checkout/paypal/capture/b81d04f6a2');

        expect($firewall->inspect($visitor)->action)->toBe(Action::Deny)
            ->and($this->rules->count())->toBe(0)
            ->and(array_map(get_class(...), $this->events->events))->toBe([VisitorBlocked::class]);
    });

    it('challenges a visitor with a temporary ban on a trap, as its stored rule says, without a new ban', function () {
        // The stored rules run first: the visitor sees the CAPTCHA, and the trap does not escalate it.
        $firewall = ($this->firewall)($this->events, $this->rules, $this->clock, $this->bans);
        $this->rules->save(Rule::temporaryDeny('203.0.113.9', Reason::MinutelyLimit, $this->clock->now(), $this->clock->now()->modify('+600 seconds')));

        expect($firewall->inspect(($this->trap)('203.0.113.9'))->action)->toBe(Action::Challenge)
            ->and($this->rules->find('203.0.113.9')?->type)->toBe(RuleType::TemporaryDeny);
    });

    it('only denies without RequestedBans', function () {
        $verdict = ($this->firewall)($this->events, $this->rules, $this->clock, null)->inspect(($this->trap)('203.0.113.7'));

        expect($verdict->action)->toBe(Action::Deny)
            ->and($verdict->visibleContext())->toBe([])
            ->and($this->rules->count())->toBe(0);
    });
});
