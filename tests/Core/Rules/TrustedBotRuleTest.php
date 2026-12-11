<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Tests\Core\Fakes\FakeResolver;

const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

function googleResolver(): FakeResolver
{
    return new FakeResolver(
        [
            '66.249.66.1' => 'crawl-66-249-66-1.googlebot.com',
            '2001:4860:4801:1::1' => 'crawl-v6.googlebot.com',
            '203.0.113.5' => 'crawl-66-249-66-1.googlebot.com',
            '203.0.113.6' => 'crawl.evilgooglebot.com',
        ],
        [
            'crawl-66-249-66-1.googlebot.com' => ['66.249.66.1'],
            'crawl-v6.googlebot.com' => ['2001:4860:4801:1:0:0:0:1'],
            'crawl.evilgooglebot.com' => ['203.0.113.6'],
        ],
    );
}

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
});

/**
 * A rule with a fresh in-memory store.
 *
 * @param  mixed  ...$options  Named TrustedBotRule options after the clock.
 */
function botRule(FakeResolver $resolver, ?FrozenClock $clock = null, mixed ...$options): TrustedBotRule
{
    $clock ??= new FrozenClock(1_728_000_000);

    return new TrustedBotRule($resolver, new InMemoryCounterStore($clock), $clock, ...$options);
}

it('allows a crawler verified by reverse and forward DNS', function (string $ip) {
    $verdict = botRule(googleResolver())->inspect(new Visitor($ip, GOOGLEBOT));

    expect($verdict?->action)->toBe(Action::Allow)
        ->and($verdict?->reason)->toBe(Reason::TrustedBot)
        ->and($verdict?->detail)->toBe('google');
})->with(['66.249.66.1', '2001:4860:4801:1::1']);

it('denies an impostor whose PTR record is forged', function () {
    // 203.0.113.5 claims a googlebot.com PTR, but that name does not resolve back.
    $verdict = botRule(googleResolver())->inspect(new Visitor('203.0.113.5', GOOGLEBOT));

    expect($verdict?->action)->toBe(Action::Deny)
        ->and($verdict?->reason)->toBe(Reason::FakeTrustedBot);
});

it('denies an impostor under a look-alike domain or without PTR', function (string $ip) {
    expect(botRule(googleResolver())->inspect(new Visitor($ip, GOOGLEBOT))?->reason)
        ->toBe(Reason::FakeTrustedBot);
})->with(['203.0.113.6', '203.0.113.7']);

it('lets impostors continue when asked not to deny them', function () {
    expect(botRule(googleResolver(), denyImpostors: false)->inspect(new Visitor('203.0.113.7', GOOGLEBOT)))
        ->toBeNull();
});

it('does no DNS lookup for visitors that do not claim to be a bot', function () {
    $resolver = googleResolver();

    expect(botRule($resolver)->inspect(new Visitor('66.249.66.1', 'Mozilla/5.0 Firefox/133.0')))->toBeNull()
        ->and($resolver->lookups)->toBeEmpty();
});

it('only accepts the domains of the bot the user agent claims', function () {
    $resolver = new FakeResolver(['192.0.2.1' => 'msnbot-1.search.msn.com'], ['msnbot-1.search.msn.com' => ['192.0.2.1']]);

    expect(botRule($resolver)->inspect(new Visitor('192.0.2.1', GOOGLEBOT))?->reason)
        ->toBe(Reason::FakeTrustedBot)
        ->and(botRule($resolver)->inspect(new Visitor('192.0.2.1', 'Mozilla/5.0 (compatible; bingbot/2.0)'))?->detail)
        ->toBe('bing');
});

it('accepts custom bots', function () {
    $resolver = new FakeResolver(['192.0.2.9' => 'a.crawler.example.org'], ['a.crawler.example.org' => ['192.0.2.9']]);
    $rule = botRule($resolver, bots: [new TrustedBot('example', ['ExampleBot'], ['crawler.example.org'])]);

    expect($rule->inspect(new Visitor('192.0.2.9', 'ExampleBot/1.0'))?->detail)->toBe('example')
        ->and($rule->inspect(new Visitor('192.0.2.9', GOOGLEBOT)))->toBeNull();
});

it('ships defaults for the search engines and social networks 2.x trusted', function () {
    $names = array_map(fn (TrustedBot $bot) => $bot->name, TrustedBot::defaults());

    expect($names)->toBe(['google', 'bing', 'yahoo', 'yandex', 'facebook', 'twitter']);
});

it('validates bot definitions', function (callable $make) {
    $make();
})->throws(InvalidArgumentException::class)->with([
    'blank name' => [fn () => new TrustedBot(' ', ['x'], ['x.com'])],
    'no user agents' => [fn () => new TrustedBot('x', [], ['x.com'])],
    'no domains' => [fn () => new TrustedBot('x', ['x'], [])],
    'not a bot' => [fn () => botRule(new FakeResolver, bots: [['name' => 'x']])],
    'zero lookups per client' => [fn () => botRule(new FakeResolver, lookupsPerClient: 0)],
    'zero lookups in total' => [fn () => botRule(new FakeResolver, lookupsTotal: 0)],
    'zero memory' => [fn () => botRule(new FakeResolver, rememberImpostors: 0)],
    'IPv6 prefix' => [fn () => botRule(new FakeResolver, ipv6Prefix: 129)],
]);

it('remembers a verified crawler instead of looking it up again', function () {
    $resolver = googleResolver();
    $rule = botRule($resolver, $this->clock, lookupsPerClient: 1);

    for ($i = 0; $i < 20; $i++) {
        expect($rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT))?->action)->toBe(Action::Allow);
    }

    expect($resolver->lookups)->toBe(['ptr 66.249.66.1', 'addr crawl-66-249-66-1.googlebot.com']);

    // The memory expires, and the crawler is verified afresh.
    $this->clock->advance(3601);
    $rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT));

    expect($resolver->lookups)->toHaveCount(4);
});

it('remembers an impostor for a shorter time', function () {
    $resolver = googleResolver();
    $rule = botRule($resolver, $this->clock, rememberImpostors: 60);

    for ($i = 0; $i < 20; $i++) {
        expect($rule->inspect(new Visitor('203.0.113.7', GOOGLEBOT))?->reason)->toBe(Reason::FakeTrustedBot);
    }

    expect($resolver->lookups)->toBe(['ptr 203.0.113.7']);

    $this->clock->advance(61);
    $rule->inspect(new Visitor('203.0.113.7', GOOGLEBOT));

    expect($resolver->lookups)->toHaveCount(2);
});

it('remembers each spelling of an address as one', function () {
    $resolver = googleResolver();
    $rule = botRule($resolver);

    $rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT));

    expect($rule->inspect(new Visitor('::ffff:66.249.66.1', GOOGLEBOT))?->action)->toBe(Action::Allow)
        ->and($resolver->lookups)->toHaveCount(2);
});

it('does not let a verification for one bot vouch for another', function () {
    $resolver = googleResolver();
    $rule = botRule($resolver);

    $rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT));

    expect($rule->inspect(new Visitor('66.249.66.1', 'Mozilla/5.0 (compatible; bingbot/2.0)'))?->reason)
        ->toBe(Reason::FakeTrustedBot);
});

it('caps fresh lookups per IPv6 network, so rotating addresses cannot tie up workers', function () {
    $resolver = new FakeResolver;
    $rule = botRule($resolver, $this->clock, lookupsPerClient: 3, lookupsTotal: null);
    $verdicts = [];

    // Every request comes from a new address in the same /64.
    for ($i = 1; $i <= 50; $i++) {
        $verdicts[] = $rule->inspect(new Visitor(sprintf('2001:db8:1:2::%x', $i), GOOGLEBOT));
    }

    expect($resolver->lookups)->toHaveCount(3)
        // Over budget, a claim is neither verified nor denied: it goes on to the filters.
        ->and(array_slice($verdicts, 3))->each->toBeNull()
        ->and($verdicts[0]?->reason)->toBe(Reason::FakeTrustedBot);

    // Another network has its own budget.
    $rule->inspect(new Visitor('2001:db8:1:3::1', GOOGLEBOT));
    expect($resolver->lookups)->toHaveCount(4);

    // The budget is per minute.
    $this->clock->advance(60);
    $rule->inspect(new Visitor('2001:db8:1:2::ffff', GOOGLEBOT));
    expect($resolver->lookups)->toHaveCount(5);
});

it('keeps the budget in the store, so rules built per request share it', function () {
    $resolver = new FakeResolver;
    $store = new InMemoryCounterStore($this->clock);

    // PHP-FPM builds the rule anew for each request; only the store is shared.
    for ($i = 1; $i <= 10; $i++) {
        $rule = new TrustedBotRule($resolver, $store, $this->clock, lookupsPerClient: 3, lookupsTotal: null);
        $rule->inspect(new Visitor(sprintf('2001:db8:1:2::%x', $i), GOOGLEBOT));
    }

    expect($resolver->lookups)->toHaveCount(3);
});

it('caps fresh lookups across all clients', function () {
    $resolver = new FakeResolver;
    $rule = botRule($resolver, lookupsPerClient: 10, lookupsTotal: 5);

    // A /48 holds 65536 /64 networks; the total cap still holds.
    for ($i = 1; $i <= 50; $i++) {
        $rule->inspect(new Visitor(sprintf('2001:db8:1:%x::1', $i), GOOGLEBOT));
    }

    expect($resolver->lookups)->toHaveCount(5);
});

it('still serves remembered crawlers when the budget is spent', function () {
    $resolver = googleResolver();
    $rule = botRule($resolver, lookupsTotal: 1);

    $rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT));
    $rule->inspect(new Visitor('203.0.113.9', GOOGLEBOT));

    expect($rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT))?->action)->toBe(Action::Allow)
        ->and($resolver->lookups)->toHaveCount(2);
});

it('says which addresses it verified recently, without a lookup', function () {
    $clock = new FrozenClock(1_728_000_000);
    $resolver = googleResolver();
    $rule = botRule($resolver, $clock, rememberVerified: 60);

    expect($rule->isVerified('66.249.66.1'))->toBeFalse();

    $rule->inspect(new Visitor('66.249.66.1', GOOGLEBOT));
    $rule->inspect(new Visitor('2001:4860:4801:1::1', GOOGLEBOT));
    $rule->inspect(new Visitor('203.0.113.6', GOOGLEBOT));
    $lookups = $resolver->lookups;

    expect($rule->isVerified('66.249.66.1'))->toBeTrue()
        ->and($rule->isVerified('2001:4860:4801:0001:0:0:0:1'))->toBeTrue()
        ->and($rule->isVerified('203.0.113.6'))->toBeFalse()
        ->and($rule->isVerified('not an ip'))->toBeFalse()
        ->and($resolver->lookups)->toBe($lookups);

    $clock->advance(61);

    expect($rule->isVerified('66.249.66.1'))->toBeFalse();
});
