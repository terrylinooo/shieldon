<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\Visitor;

it('denies user agents containing a listed fragment, case-insensitively', function () {
    $verdict = (new UserAgentRule(['AhrefsBot', 'semrush']))
        ->inspect(new Visitor('192.0.2.1', 'Mozilla/5.0 (compatible; SemrushBot/7~bl)'));

    expect($verdict?->reason)->toBe(Reason::UserAgentDenied)
        ->and($verdict?->detail)->toBe('semrush');
});

it('passes other user agents', function () {
    $rule = new UserAgentRule(['AhrefsBot']);

    expect($rule->inspect(new Visitor('192.0.2.1', 'Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0')))->toBeNull();
});

it('treats fragments as text, not patterns', function () {
    $rule = new UserAgentRule(['bot.*(', 'a|b']);

    expect($rule->inspect(new Visitor('192.0.2.1', 'abot-crawler')))->toBeNull()
        ->and($rule->inspect(new Visitor('192.0.2.1', 'xx bot.*( yy'))?->detail)->toBe('bot.*(');
});

it('denies an empty or blank user agent only when asked to', function (string $userAgent) {
    expect((new UserAgentRule)->inspect(new Visitor('192.0.2.1', $userAgent)))->toBeNull()
        ->and((new UserAgentRule(denyEmpty: true))->inspect(new Visitor('192.0.2.1', $userAgent))?->reason)
        ->toBe(Reason::UserAgentDenied);
})->with(['', "  \t"]);

it('rejects blank fragments, which would match everyone', function () {
    new UserAgentRule(['curl', ' ']);
})->throws(InvalidArgumentException::class);
