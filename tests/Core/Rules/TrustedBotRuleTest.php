<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Visitor;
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

it('allows a crawler verified by reverse and forward DNS', function (string $ip) {
    $verdict = (new TrustedBotRule(googleResolver()))->inspect(new Visitor($ip, GOOGLEBOT));

    expect($verdict?->action)->toBe(Action::Allow)
        ->and($verdict?->reason)->toBe(Reason::TrustedBot)
        ->and($verdict?->detail)->toBe('google');
})->with(['66.249.66.1', '2001:4860:4801:1::1']);

it('denies an impostor whose PTR record is forged', function () {
    // 203.0.113.5 claims a googlebot.com PTR, but that name does not resolve back.
    $verdict = (new TrustedBotRule(googleResolver()))->inspect(new Visitor('203.0.113.5', GOOGLEBOT));

    expect($verdict?->action)->toBe(Action::Deny)
        ->and($verdict?->reason)->toBe(Reason::FakeTrustedBot);
});

it('denies an impostor under a look-alike domain or without PTR', function (string $ip) {
    expect((new TrustedBotRule(googleResolver()))->inspect(new Visitor($ip, GOOGLEBOT))?->reason)
        ->toBe(Reason::FakeTrustedBot);
})->with(['203.0.113.6', '203.0.113.7']);

it('lets impostors continue when asked not to deny them', function () {
    expect((new TrustedBotRule(googleResolver(), denyImpostors: false))->inspect(new Visitor('203.0.113.7', GOOGLEBOT)))
        ->toBeNull();
});

it('does no DNS lookup for visitors that do not claim to be a bot', function () {
    $resolver = googleResolver();

    expect((new TrustedBotRule($resolver))->inspect(new Visitor('66.249.66.1', 'Mozilla/5.0 Firefox/133.0')))->toBeNull()
        ->and($resolver->lookups)->toBeEmpty();
});

it('only accepts the domains of the bot the user agent claims', function () {
    $resolver = new FakeResolver(['192.0.2.1' => 'msnbot-1.search.msn.com'], ['msnbot-1.search.msn.com' => ['192.0.2.1']]);

    expect((new TrustedBotRule($resolver))->inspect(new Visitor('192.0.2.1', GOOGLEBOT))?->reason)
        ->toBe(Reason::FakeTrustedBot)
        ->and((new TrustedBotRule($resolver))->inspect(new Visitor('192.0.2.1', 'Mozilla/5.0 (compatible; bingbot/2.0)'))?->detail)
        ->toBe('bing');
});

it('accepts custom bots', function () {
    $resolver = new FakeResolver(['192.0.2.9' => 'a.crawler.example.org'], ['a.crawler.example.org' => ['192.0.2.9']]);
    $rule = new TrustedBotRule($resolver, [new TrustedBot('example', ['ExampleBot'], ['crawler.example.org'])]);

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
    'not a bot' => [fn () => new TrustedBotRule(new FakeResolver, [['name' => 'x']])],
]);
