<?php

declare(strict_types=1);

use Shieldon\Core\Honeypot\InvalidTrapFile;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\Visitor;

function trapSet(string ...$paths): TrapSet
{
    return new TrapSet(
        array_map(static fn (string $path): Trap => new Trap($path, 'paypal', 'paypalCapture'), $paths),
        new DateTimeImmutable('2026-12-13T08:00:00+00:00'),
    );
}

function trapRequest(string $path, string $method = 'GET'): Visitor
{
    return new Visitor('203.0.113.7', method: $method, path: $path);
}

it('matches a request for a trap whatever the method', function (string $method) {
    $traps = trapSet('/checkout/paypal/capture/7f3a9c2e');

    expect($traps->match(trapRequest('/checkout/paypal/capture/7f3a9c2e', $method))?->path)->toBe('/checkout/paypal/capture/7f3a9c2e');
})->with(['GET', 'HEAD', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'PATCH']);

it('matches the spellings a router or a server reads as the trap', function (string $path) {
    expect(trapSet('/checkout/paypal/capture/7f3a9c2e')->match(trapRequest($path)))->not->toBeNull();
})->with([
    'a trailing slash' => '/checkout/paypal/capture/7f3a9c2e/',
    'letter case' => '/Checkout/PayPal/CAPTURE/7F3A9C2E',
    'a query string' => '/checkout/paypal/capture/7f3a9c2e?token=1',
    'a fragment' => '/checkout/paypal/capture/7f3a9c2e#x',
    'percent-encoded letters' => '/checkout/%70aypal/capture/7f3a9c2e',
    'an encoded slash' => '/checkout/paypal%2Fcapture/7f3a9c2e',
    'a doubled slash' => '//checkout//paypal/capture/7f3a9c2e',
    'dot segments' => '/checkout/x/../paypal/./capture/7f3a9c2e',
]);

it('does not match other paths', function (string $path) {
    expect(trapSet('/checkout/paypal/capture/7f3a9c2e')->match(trapRequest($path)))->toBeNull();
})->with([
    'the root' => '/',
    'a prefix' => '/checkout/paypal/capture',
    'a longer path' => '/checkout/paypal/capture/7f3a9c2e/x',
    'another token' => '/checkout/paypal/capture/7f3a9c2f',
    'encoded twice' => '/checkout/%2570aypal/capture/7f3a9c2e',
]);

it('reads and writes the trap file format', function () {
    $json = trapSet('/checkout/paypal/capture/7f3a9c2e', '/api/v2/orders/482107/refund')->toJson();
    $read = TrapSet::fromJson($json);

    expect(json_decode($json, true))->toBe([
        'version' => 1,
        'generated_at' => '2026-12-13T08:00:00+00:00',
        'traps' => [
            ['path' => '/checkout/paypal/capture/7f3a9c2e', 'family' => 'paypal', 'name' => 'paypalCapture'],
            ['path' => '/api/v2/orders/482107/refund', 'family' => 'paypal', 'name' => 'paypalCapture'],
        ],
    ])
        ->and($json)->toContain('"/checkout/paypal/capture/7f3a9c2e"')
        ->and($read->traps)->toEqual(trapSet('/checkout/paypal/capture/7f3a9c2e', '/api/v2/orders/482107/refund')->traps)
        ->and($read->generatedAt->format(DATE_ATOM))->toBe('2026-12-13T08:00:00+00:00')
        ->and($read->has('/API/V2/ORDERS/482107/REFUND'))->toBeTrue()
        ->and($read->has('/api/v2/orders'))->toBeFalse();
});

it('refuses a file that is not a trap file', function (string $json, string $message) {
    expect(fn () => TrapSet::fromJson($json))->toThrow(InvalidTrapFile::class, $message);
})->with([
    'not JSON' => ['{', 'not valid JSON'],
    'a list' => ['[]', '"version": 1'],
    'another version' => ['{"version": 2}', '"version": 1'],
    'no time' => ['{"version": 1, "traps": []}', 'generated_at'],
    'a bad time' => ['{"version": 1, "generated_at": "yesterday-ish", "traps": []}', 'generated_at'],
    'no traps' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z"}', '"traps", a list'],
    'traps as an object' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": {"a": 1}}', '"traps", a list'],
    'an empty list' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": []}', 'from 1 to 500 traps, 0 given'],
    'a trap without a name' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": [{"path": "/a/b", "family": "x"}]}', 'Trap 1 needs'],
    'a trap that is a string' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": ["/a/b"]}', 'Trap 1 needs'],
    'a path listed twice' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": [{"path": "/a/b", "family": "x", "name": "a"}, {"path": "/A/B", "family": "x", "name": "b"}]}', 'listed twice'],
    'too deep' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": [{"path": [[[[[[[1]]]]]]]}]}', 'not valid JSON'],
    // Words strtotime() reads, which the Vite plugin does not.
    'a relative time' => ['{"version": 1, "generated_at": "now", "traps": []}', 'generated_at'],
    'a date alone' => ['{"version": 1, "generated_at": "2026-12-13", "traps": []}', 'generated_at'],
    'a time without its offset' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00", "traps": []}', 'generated_at'],
]);

it('reads what the Vite plugin reads: version 1.0, a time in UTC or with an offset, nesting up to the limit', function (string $json) {
    expect(TrapSet::fromJson($json)->traps)->toHaveCount(1);
})->with([
    'version 1.0' => ['{"version": 1.0, "generated_at": "2026-12-13T08:00:00Z", "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}'],
    'fractions of a second' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00.5+08:00", "traps": [{"path": "/a/b", "family": "x", "name": "ab"}]}'],
    // An unknown key nested to MAX_DEPTH, as test/honeypot-plugin.test.ts reads it too.
    'nested to the limit' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": [{"path": "/a/b", "family": "x", "name": "ab", "note": [[[[1]]]]}]}'],
]);

it('refuses more traps than a file may hold', function () {
    $paths = array_map(static fn (int $i): string => '/api/orders/'.$i, range(1, TrapSet::MAX_TRAPS + 1));

    expect(fn () => trapSet(...$paths))->toThrow(InvalidTrapFile::class, 'from 1 to 500 traps, 501 given');
});

it('refuses a path that could match more than itself or read two ways', function (string $path) {
    expect(fn () => new Trap($path, 'paypal', 'paypalCapture'))->toThrow(InvalidTrapFile::class, 'is not a trap path');
})->with([
    'the root' => '/',
    'one segment' => '/login',
    'no leading slash' => 'checkout/paypal',
    'a trailing slash' => '/checkout/paypal/',
    'a doubled slash' => '/checkout//paypal',
    'a dot segment' => '/checkout/./paypal',
    'a dot-dot segment' => '/checkout/../paypal',
    'a query' => '/checkout/paypal?x=1',
    'a percent sign' => '/checkout/%70aypal',
    'a space' => '/checkout/pay pal',
    'a wildcard' => '/checkout/*',
    'non-ASCII' => '/checkout/päypal',
    'thirteen segments' => str_repeat('/a', 13),
    'too long' => '/checkout/'.str_repeat('a', 200),
]);

it('refuses a family or a name that does not fit', function (string $family, string $name, string $message) {
    expect(fn () => new Trap('/checkout/paypal', $family, $name))->toThrow(InvalidTrapFile::class, $message);
})->with([
    'an upper case family' => ['PayPal', 'paypal', 'has the family'],
    'a blank family' => ['', 'paypal', 'has the family'],
    'a name with a dash' => ['paypal', 'pay-pal', 'not a JavaScript identifier'],
    'a name starting with a digit' => ['paypal', '1paypal', 'not a JavaScript identifier'],
]);

it('takes the longest path and the most segments it allows', function () {
    $longest = '/'.str_repeat('a', Trap::MAX_PATH - 3).'/b';

    expect((new Trap($longest, 'x', '$x_1'))->path)->toBe($longest)
        ->and((new Trap(str_repeat('/a', 12), 'x', 'x'))->key())->toBe(str_repeat('/a', 12));
});
