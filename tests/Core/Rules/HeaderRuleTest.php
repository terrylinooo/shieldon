<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Visitor;

function browserHeaders(array $extra = []): array
{
    return [
        'Accept' => 'text/html',
        'Accept-Language' => 'en',
        'Accept-Encoding' => 'gzip',
        ...$extra,
    ];
}

it('denies a header containing a listed fragment', function () {
    $rule = new HeaderRule(['X-Scanner' => ['sqlmap', 'nikto'], 'Via' => 'evil-proxy']);

    expect($rule->inspect(new Visitor('192.0.2.1', headers: ['x-scanner' => 'Nikto/2.5']))?->reason)
        ->toBe(Reason::HeaderDenied)
        ->and($rule->inspect(new Visitor('192.0.2.1', headers: ['Via' => '1.1 EVIL-PROXY']))?->detail)
        ->toBe('via')
        ->and($rule->inspect(new Visitor('192.0.2.1', headers: ['Via' => '1.1 cdn'])))->toBeNull()
        ->and($rule->inspect(new Visitor('192.0.2.1')))->toBeNull();
});

it('denies a request missing a required header', function () {
    $rule = new HeaderRule(require: ['Accept', 'Accept-Language', 'Accept-Encoding']);

    expect($rule->inspect(new Visitor('192.0.2.1', headers: browserHeaders())))->toBeNull();

    $verdict = $rule->inspect(new Visitor('192.0.2.1', headers: ['Accept' => 'text/html', 'Accept-Encoding' => 'gzip']));

    expect($verdict?->reason)->toBe(Reason::HeaderDenied)
        ->and($verdict?->detail)->toBe('missing accept-language');
});

it('treats a blank required header as missing', function () {
    $rule = new HeaderRule(require: ['Accept-Language']);

    expect($rule->inspect(new Visitor('192.0.2.1', headers: ['Accept-Language' => '  ']))?->reason)
        ->toBe(Reason::HeaderDenied);
});

it('does nothing without configuration', function () {
    expect((new HeaderRule)->inspect(new Visitor('192.0.2.1')))->toBeNull();
});

it('rejects blank header names and fragments', function (array $deny, array $require) {
    new HeaderRule($deny, $require);
})->throws(InvalidArgumentException::class)->with([
    'blank deny name' => [[' ' => 'x'], []],
    'blank fragment' => [['Via' => ''], []],
    'blank required name' => [[], ['']],
    'non-string required name' => [[], [42]],
]);
