<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Visitor;

it('normalizes header names to lower case', function () {
    $visitor = new Visitor('203.0.113.7', headers: ['User-Agent' => 'curl/8', 'X-Custom' => 'yes']);

    expect($visitor->header('user-agent'))->toBe('curl/8')
        ->and($visitor->header('X-CUSTOM'))->toBe('yes')
        ->and($visitor->header('missing'))->toBeNull();
});

it('accepts IPv6 addresses', function () {
    expect((new Visitor('2001:db8::1'))->ip)->toBe('2001:db8::1');
});

it('keeps the IP in canonical form, so every spelling is one visitor', function () {
    expect((new Visitor('2001:DB8:0:0:0:0:0:1'))->ip)->toBe('2001:db8::1')
        ->and((new Visitor('::ffff:203.0.113.7'))->ip)->toBe('203.0.113.7');
});

it('rejects an invalid IP address', function () {
    new Visitor('not-an-ip');
})->throws(InvalidArgumentException::class);

it('reads cookies from the raw Cookie header', function () {
    $visitor = new Visitor('203.0.113.7', headers: ['Cookie' => 'a=1; ssjd = 2 ;b=x=y; ssjd=3; flag']);

    expect($visitor->cookie('ssjd'))->toBe('2')
        ->and($visitor->cookie('b'))->toBe('x=y')
        ->and($visitor->cookie('flag'))->toBeNull()
        ->and($visitor->cookie('missing'))->toBeNull()
        ->and($visitor->cookie(''))->toBeNull()
        ->and((new Visitor('203.0.113.7'))->cookie('a'))->toBeNull();
});
