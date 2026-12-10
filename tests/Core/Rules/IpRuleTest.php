<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Visitor;

it('passes visitors on neither list to the next stage', function () {
    expect((new IpRule(['192.0.2.1'], ['198.51.100.0/24']))->inspect(new Visitor('203.0.113.1')))->toBeNull();
});

it('allows listed addresses and ranges', function (string $ip) {
    $verdict = (new IpRule(allow: ['192.0.2.1', '2001:db8::/32']))->inspect(new Visitor($ip));

    expect($verdict?->action)->toBe(Action::Allow)
        ->and($verdict?->reason)->toBe(Reason::IpAllowed);
})->with(['192.0.2.1', '2001:db8:dead:beef::1', '::ffff:192.0.2.1']);

it('denies listed addresses and ranges and names the entry', function () {
    $verdict = (new IpRule(deny: ['198.51.100.0/24', '2001:db8::/48']))->inspect(new Visitor('2001:db8:0:1::9'));

    expect($verdict?->action)->toBe(Action::Deny)
        ->and($verdict?->reason)->toBe(Reason::IpDenied)
        ->and($verdict?->detail)->toBe('2001:db8::/48');
});

it('lets the allow list win over the deny list', function () {
    $verdict = (new IpRule(['192.0.2.7'], ['192.0.2.0/24']))->inspect(new Visitor('192.0.2.7'));

    expect($verdict?->reason)->toBe(Reason::IpAllowed);
});

it('denies everyone else when denyAll is on', function () {
    $rule = new IpRule(['192.0.2.7'], denyAll: true);

    expect($rule->inspect(new Visitor('192.0.2.7'))?->action)->toBe(Action::Allow)
        ->and($rule->inspect(new Visitor('192.0.2.8'))?->action)->toBe(Action::Deny)
        ->and($rule->inspect(new Visitor('192.0.2.8'))?->reason)->toBe(Reason::IpDenied);
});

it('accepts any iterable list', function () {
    $rule = new IpRule(deny: (function () {
        yield '192.0.2.1';
    })());

    expect($rule->inspect(new Visitor('192.0.2.1'))?->action)->toBe(Action::Deny);
});

it('fails loudly on a malformed entry instead of ignoring it', function () {
    new IpRule(deny: ['192.0.2.0/24', '192.0.2.300']);
})->throws(InvalidArgumentException::class, '"192.0.2.300" is not a valid IP address or CIDR range.');
