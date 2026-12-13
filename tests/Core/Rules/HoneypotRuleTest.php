<?php

declare(strict_types=1);

use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Visitor;

const HONEYPOT_RULE_TRAP = '/checkout/paypal/capture/b81d04f6a2';

beforeEach(function () {
    $this->traps = new TrapSet([
        new Trap('/api/v2/payments/apple-pay/validate-merchant/7f3a9c2e', 'apple-pay', 'paymentsApplePayValidateMerchant'),
        new Trap(HONEYPOT_RULE_TRAP, 'paypal', 'checkoutPaypalCapture'),
    ], new DateTimeImmutable('2026-12-13T08:00:00Z'));
});

/**
 * @param  array<string, string>  $headers
 */
function trapVisitor(string $userAgent = 'curl/8.5', array $headers = [], string $path = HONEYPOT_RULE_TRAP): Visitor
{
    return new Visitor('203.0.113.7', $userAgent, $headers, path: $path);
}

it('describes itself as a rule that denies and asks for bans, checked in memory', function () {
    $stage = HoneypotRule::describe();

    expect($stage->id)->toBe('honeypot')
        ->and($stage->kind)->toBe(StageKind::Rule)
        ->and($stage->verdicts)->toBe([Action::Deny])
        ->and($stage->cost)->toBe(StageCost::Memory)
        ->and($stage->bans)->toBeTrue()
        ->and($stage->settings)->toBe(['honeypot.']);
});

it('denies a request for a trap and asks for a ban of a day', function () {
    $verdict = (new HoneypotRule($this->traps))->inspect(new Visitor('203.0.113.7', 'curl/8.5', method: 'POST', path: '/Checkout/PayPal/capture/b81d04f6a2/?x=1'));

    expect($verdict)
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::Honeypot)
        ->detail->toBe(HONEYPOT_RULE_TRAP)
        ->context->toBe([])
        ->and($verdict?->ban)->toEqual(new BanRequest(86400))
        ->and($verdict?->visibleContext())->toBe([]);
});

it('asks for the ban it is set to, or one for good', function (?int $seconds) {
    expect((new HoneypotRule($this->traps, $seconds))->inspect(trapVisitor())?->ban)->toEqual(new BanRequest($seconds));
})->with([
    'an hour' => [3600],
    'for good' => [null],
]);

it('lets every other request through', function (string $path) {
    expect((new HoneypotRule($this->traps))->inspect(trapVisitor(path: $path)))->toBeNull();
})->with(['/', '/checkout/paypal/capture', '/api/v2/payments/apple-pay/validate-merchant', HONEYPOT_RULE_TRAP.'/more']);

it('bans a request a script of the site made, or one without Sec-Fetch headers', function (array $headers) {
    expect((new HoneypotRule($this->traps))->inspect(trapVisitor('Mozilla/5.0', $headers))?->ban)->toEqual(new BanRequest(86400));
})->with([
    'no Sec-Fetch headers, as scanners send' => [[]],
    'fetch() from the site' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors']],
    'fetch() with mode same-origin' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'same-origin']],
    'fetch() typed in the console of a new tab' => [['sec-fetch-site' => 'none', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors']],
    'any letter case and spaces' => [['sec-fetch-site' => ' Same-Origin ', 'sec-fetch-dest' => 'EMPTY', 'sec-fetch-mode' => 'CORS']],
]);

it('denies without a ban what a browser fetched for another site, as a page part, a ping or a prefetch', function (array $headers, string $says) {
    $verdict = (new HoneypotRule($this->traps))->inspect(trapVisitor('Mozilla/5.0', $headers));

    expect($verdict)
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::Honeypot)
        ->ban->toBeNull()
        ->detail->toBe(HONEYPOT_RULE_TRAP.', '.$says.': a browser\'s request, not banned');
})->with([
    'an <img> on another site' => [['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors'], 'Sec-Fetch-Site cross-site, Sec-Fetch-Dest image, Sec-Fetch-Mode no-cors'],
    'a link followed from another site' => [['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'document', 'sec-fetch-mode' => 'navigate'], 'Sec-Fetch-Site cross-site, Sec-Fetch-Dest document, Sec-Fetch-Mode navigate'],
    'fetch() from a sibling subdomain' => [['sec-fetch-site' => 'same-site', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors'], 'Sec-Fetch-Site same-site, Sec-Fetch-Dest empty, Sec-Fetch-Mode cors'],
    'an <img> in a comment on the site' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors'], 'Sec-Fetch-Site same-origin, Sec-Fetch-Dest image, Sec-Fetch-Mode no-cors'],
    'an <a ping> in a comment on the site' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'no-cors'], 'Sec-Fetch-Site same-origin, Sec-Fetch-Dest empty, Sec-Fetch-Mode no-cors'],
    'a <link rel=prefetch> on the site' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors', 'sec-purpose' => 'prefetch'], 'Sec-Fetch-Site same-origin, Sec-Fetch-Dest empty, Sec-Fetch-Mode cors, Sec-Purpose prefetch'],
    'a prefetch without Sec-Fetch headers' => [['sec-purpose' => 'prefetch'], 'Sec-Fetch-Site -, Sec-Fetch-Dest -, Sec-Fetch-Mode -, Sec-Purpose prefetch'],
    'a link opened from a mail' => [['sec-fetch-site' => 'none', 'sec-fetch-dest' => 'document', 'sec-fetch-mode' => 'navigate'], 'Sec-Fetch-Site none, Sec-Fetch-Dest document, Sec-Fetch-Mode navigate'],
    'no mode' => [['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'empty'], 'Sec-Fetch-Site same-origin, Sec-Fetch-Dest empty, Sec-Fetch-Mode -'],
    'a destination alone' => [['sec-fetch-dest' => 'script'], 'Sec-Fetch-Site -, Sec-Fetch-Dest script, Sec-Fetch-Mode -'],
    'a site alone' => [['sec-fetch-site' => 'cross-site'], 'Sec-Fetch-Site cross-site, Sec-Fetch-Dest -, Sec-Fetch-Mode -'],
    'a mode alone' => [['sec-fetch-mode' => 'cors'], 'Sec-Fetch-Site -, Sec-Fetch-Dest -, Sec-Fetch-Mode cors'],
    // The trade-off: a scanner saying so escapes the ban, not the denial.
    'a scanner forging cross-site' => [['sec-fetch-site' => 'cross-site'], 'Sec-Fetch-Site cross-site, Sec-Fetch-Dest -, Sec-Fetch-Mode -'],
]);

it('bans what a browser fetched for another site once set to', function () {
    $embedded = trapVisitor('Mozilla/5.0', ['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors']);
    $sibling = trapVisitor('Mozilla/5.0', ['sec-fetch-site' => 'same-site', 'sec-fetch-dest' => 'empty', 'sec-fetch-mode' => 'cors']);
    $comment = trapVisitor('Mozilla/5.0', ['sec-fetch-site' => 'same-origin', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors']);
    $on = new HoneypotRule($this->traps, banCrossSite: true);

    expect((new HoneypotRule($this->traps))->inspect($embedded)?->ban)->toBeNull()
        ->and($on->inspect($embedded))->detail->toBe(HONEYPOT_RULE_TRAP)->ban->toEqual(new BanRequest(86400))
        ->and($on->inspect($sibling)?->ban)->toEqual(new BanRequest(86400))
        // A page of the site itself is not another site's.
        ->and($on->inspect($comment)?->ban)->toBeNull();
});

it('bans a client claiming to be a trusted crawler for 10 minutes at most', function (?int $seconds, int $asked) {
    $googlebot = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
    $verdict = (new HoneypotRule($this->traps, $seconds, TrustedBot::defaults()))->inspect(trapVisitor($googlebot));

    expect($verdict)
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::Honeypot)
        ->detail->toBe(HONEYPOT_RULE_TRAP.', claims google unverified')
        ->and($verdict?->ban)->toEqual(new BanRequest($asked));
})->with([
    'a day set' => [86400, HoneypotRule::CLAIMED_CRAWLER_SECONDS],
    'for good set' => [null, HoneypotRule::CLAIMED_CRAWLER_SECONDS],
    'less set' => [60, 60],
]);

it('exempts no crawler unless given: a claimed Googlebot is banned a full day', function () {
    $googlebot = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    expect((new HoneypotRule($this->traps))->inspect(trapVisitor($googlebot)))
        ->detail->toBe(HONEYPOT_RULE_TRAP)
        ->ban->toEqual(new BanRequest(86400));
});

it('takes the crawlers it is given, and none spares no one', function () {
    $stage = new HoneypotRule($this->traps, crawlers: [new TrustedBot('uptime', ['UptimeBot'], ['uptime.example'])]);

    expect($stage->inspect(trapVisitor('UptimeBot/1.0'))?->ban)->toEqual(new BanRequest(600))
        ->and($stage->inspect(trapVisitor('Googlebot/2.1'))?->ban)->toEqual(new BanRequest(86400))
        ->and((new HoneypotRule($this->traps, crawlers: []))->inspect(trapVisitor('Googlebot/2.1'))?->ban)->toEqual(new BanRequest(86400));
});

it('reads the trap file when a request reaches it, and does nothing without one', function () {
    $path = sys_get_temp_dir().'/shieldon-honeypot-'.bin2hex(random_bytes(6)).'.json';
    $file = new TrapFile($path);
    $stage = new HoneypotRule($file);

    expect($stage->inspect(trapVisitor()))->toBeNull();

    $file->write($this->traps);

    expect($stage->inspect(trapVisitor())?->reason)->toBe(Reason::Honeypot);

    file_put_contents($path, '{"version": 1');

    expect($stage->inspect(trapVisitor()))->toBeNull();

    unlink($path);
});

it('refuses a ban out of range or a crawler that is not one', function (array $arguments, string $message) {
    expect(fn () => new HoneypotRule($this->traps, ...$arguments))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no time' => [[0], 'between 1 and 3153600000 seconds (null for good), 0 given'],
    'over a hundred years' => [[3_153_600_001], 'between 1 and 3153600000'],
    'a crawler name' => [[86400, ['google']], 'must be '.TrustedBot::class.' instances'],
]);

it('refuses a ban request out of range', function (int $seconds) {
    expect(fn () => BanRequest::for($seconds))->toThrow(InvalidArgumentException::class, sprintf('A ban must last between 1 and 3153600000 seconds (null for good), %d given.', $seconds));
})->with([0, -5, 3_153_600_001]);

it('makes ban requests for a while and for good', function () {
    expect(BanRequest::for(60)->seconds)->toBe(60)
        ->and(BanRequest::forGood()->seconds)->toBeNull()
        ->and(BanRequest::for(60))->after->toBe(1)->within->toBeNull();
});

it('makes a ban request that waits for several requests within a window', function () {
    expect(BanRequest::for(60)->waitingFor(3, 600))->seconds->toBe(60)->after->toBe(3)->within->toBe(600)
        // A ban at the first request has no window to count in.
        ->and(new BanRequest(60, 1, 600))->within->toBeNull()
        ->and(BanRequest::forGood()->waitingFor(BanRequest::MAX_AFTER, BanRequest::MAX_WITHIN))->after->toBe(100)->within->toBe(86400);
});

it('refuses a wait out of range', function (int $after, ?int $within, string $message) {
    expect(fn () => new BanRequest(60, $after, $within))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no request' => [0, 600, 'A ban may wait for between 1 and 100 requests, 0 given.'],
    'too many' => [101, 600, 'A ban may wait for between 1 and 100 requests, 101 given.'],
    'no window' => [3, null, 'A ban that waits for 3 requests needs a window of between 1 and 86400 seconds, none given.'],
    'a window of nothing' => [3, 0, 'needs a window of between 1 and 86400 seconds, 0 given.'],
    'a window over a day' => [2, 86401, 'needs a window of between 1 and 86400 seconds, 86401 given.'],
]);
