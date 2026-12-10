<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Tests\Core\Fakes\FakeResolver;

it('does no lookup when nothing is configured', function () {
    $resolver = new FakeResolver;

    expect((new RdnsRule($resolver))->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($resolver->lookups)->toBeEmpty();
});

it('denies hostnames under a listed domain', function () {
    $resolver = new FakeResolver(['192.0.2.1' => 'node7.webcrawler.link', '192.0.2.2' => 'webcrawler.link.example.com']);
    $rule = new RdnsRule($resolver, ['.webcrawler.link']);

    $verdict = $rule->inspect(new Visitor('192.0.2.1'));

    expect($verdict?->reason)->toBe(Reason::RdnsDenied)
        ->and($verdict?->detail)->toBe('node7.webcrawler.link')
        ->and($rule->inspect(new Visitor('192.0.2.2')))->toBeNull()
        ->and($rule->inspect(new Visitor('192.0.2.3')))->toBeNull();
});

it('denies addresses without a PTR record when a hostname is required', function () {
    $rule = new RdnsRule(new FakeResolver, requireHostname: true);

    expect($rule->inspect(new Visitor('192.0.2.1'))?->detail)->toBe('no reverse DNS record');
});

it('requires forward-confirmed reverse DNS when asked to', function () {
    $resolver = new FakeResolver(
        ['192.0.2.1' => 'host.example.com', '192.0.2.2' => 'spoofed.example.com', '2001:db8::5' => 'v6.example.com'],
        ['host.example.com' => ['192.0.2.1'], 'spoofed.example.com' => ['198.51.100.1'], 'v6.example.com' => ['2001:db8:0:0::5']],
    );
    $rule = new RdnsRule($resolver, requireForwardMatch: true);

    expect($rule->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($rule->inspect(new Visitor('2001:db8::5')))->toBeNull()
        ->and($rule->inspect(new Visitor('192.0.2.2'))?->reason)->toBe(Reason::RdnsDenied)
        ->and($rule->inspect(new Visitor('192.0.2.3'))?->reason)->toBe(Reason::RdnsDenied);
});
