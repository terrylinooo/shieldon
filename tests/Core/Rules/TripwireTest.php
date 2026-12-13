<?php

declare(strict_types=1);

use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Tripwire;
use Shieldon\Core\Inspection\Visitor;

/**
 * @param  array<string, string>  $headers
 */
function wireVisitor(array $headers = [], string $userAgent = 'Mozilla/5.0'): Visitor
{
    return new Visitor('203.0.113.7', $userAgent, $headers, path: '/.env');
}

/** What a browser sends for each way a page on another site can make it request a URL. */
const CROSS_SITE_REQUESTS = [
    'an <img> on another site' => [['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors']],
    'a link followed from another site' => [['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'document', 'sec-fetch-mode' => 'navigate']],
    'a prefetch from another site' => [['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'no-cors', 'sec-purpose' => 'prefetch']],
    'fetch() from a sibling subdomain' => [['sec-fetch-site' => 'same-site', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors']],
    'a scanner forging cross-site alone' => [['sec-fetch-site' => 'cross-site']],
    'in another letter case' => [['sec-fetch-site' => ' Cross-Site ']],
];

it('denies, without a ban, a request a browser made for another site while the toggle is off', function (array $headers) {
    $verdict = (new Tripwire(BanRequest::for(3600)))->trip(wireVisitor($headers), Reason::ScanProbe, '/.env');

    expect($verdict->action)->toBe(Action::Deny)
        ->and($verdict->reason)->toBe(Reason::ScanProbe)
        ->and($verdict->ban)->toBeNull()
        ->and($verdict->detail)->toEndWith(': a browser\'s request, not banned')
        ->and(Tripwire::bannable(wireVisitor($headers)))->toBeFalse();
})->with(CROSS_SITE_REQUESTS);

it('bans a request made for another site, whatever its other headers, while the toggle is on', function (array $headers) {
    $verdict = (new Tripwire(BanRequest::for(3600), banCrossSite: true))->trip(wireVisitor($headers), Reason::ScanProbe, '/.env');

    expect($verdict->detail)->toBe('/.env')
        ->and($verdict->ban)->toEqual(BanRequest::for(3600))
        ->and(Tripwire::bannable(wireVisitor($headers), true))->toBeTrue();
})->with(CROSS_SITE_REQUESTS);

it('changes nothing else with the toggle on: what the site\'s own pages make stays unbanned', function (array $headers) {
    expect(Tripwire::bannable(wireVisitor($headers), true))->toBeFalse();
})->with([
    'an <img> in a comment on the site' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors']],
    'a link opened from a mail' => [['sec-fetch-site' => 'none', 'sec-fetch-dest' => 'document', 'sec-fetch-mode' => 'navigate']],
    'a prefetch without Sec-Fetch headers' => [['sec-purpose' => 'prefetch']],
    'a destination alone' => [['sec-fetch-dest' => 'script']],
]);

it('bans a scanner and the site\'s own script either way', function (bool $toggle) {
    expect(Tripwire::bannable(wireVisitor(), $toggle))->toBeTrue()
        ->and(Tripwire::bannable(wireVisitor(['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors']), $toggle))->toBeTrue();
})->with(['off' => [false], 'on' => [true]]);

it('keeps the wait of the ban for a claimed crawler, shortening only its length', function () {
    $wire = new Tripwire(BanRequest::forGood()->waitingFor(3, 600), TrustedBot::defaults());
    $verdict = $wire->trip(wireVisitor(userAgent: 'Mozilla/5.0 (compatible; Googlebot/2.1)'), Reason::ScanProbe, '/.env (dotfiles: **/.env)');

    expect($verdict->detail)->toBe('/.env (dotfiles: **/.env), claims google unverified')
        ->and($verdict->ban)->toEqual(new BanRequest(Tripwire::CLAIMED_CRAWLER_SECONDS, 3, 600))
        ->and($wire->crawlers)->toHaveCount(count(TrustedBot::defaults()));
});

it('refuses a crawler that is not a TrustedBot', function () {
    expect(fn () => new Tripwire(BanRequest::for(60), ['google']))->toThrow(InvalidArgumentException::class, 'Trusted crawlers must be '.TrustedBot::class.' instances.');
});
