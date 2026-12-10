<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use Shieldon\Core\Http\VisitorFactory;

function server(array $extra = []): array
{
    return [
        'REMOTE_ADDR' => '203.0.113.10',
        'REQUEST_METHOD' => 'post',
        'REQUEST_URI' => '/login?next=%2F#top',
        'HTTP_USER_AGENT' => 'Mozilla/5.0',
        'HTTP_ACCEPT_LANGUAGE' => 'en',
        'CONTENT_TYPE' => 'text/plain',
        'PHP_SELF' => '/index.php',
        'argv' => ['ignored'],
        ...$extra,
    ];
}

it('builds a visitor from server params', function () {
    $visitor = (new VisitorFactory)->fromServerParams(server(), 'sess-1');

    expect($visitor->ip)->toBe('203.0.113.10')
        ->and($visitor->userAgent)->toBe('Mozilla/5.0')
        ->and($visitor->method)->toBe('POST')
        ->and($visitor->path)->toBe('/login')
        ->and($visitor->sessionId)->toBe('sess-1')
        ->and($visitor->header('Accept-Language'))->toBe('en')
        ->and($visitor->header('content-type'))->toBe('text/plain')
        ->and($visitor->header('php-self'))->toBeNull();
});

it('builds a visitor from the globals', function () {
    $backup = $_SERVER;
    $_SERVER = server(['REQUEST_URI' => '/from-globals']);

    try {
        $visitor = (new VisitorFactory)->fromGlobals();
    } finally {
        $_SERVER = $backup;
    }

    expect($visitor->path)->toBe('/from-globals')
        ->and($visitor->sessionId)->toBeNull();
});

it('defaults the method and path and handles absolute-form targets', function () {
    $factory = new VisitorFactory;

    expect($factory->fromServerParams(['REMOTE_ADDR' => '192.0.2.1'])->path)->toBe('/')
        ->and($factory->fromServerParams(['REMOTE_ADDR' => '192.0.2.1'])->method)->toBe('GET')
        ->and($factory->fromServerParams(['REMOTE_ADDR' => '192.0.2.1', 'REQUEST_URI' => 'http://example.com/a/b?c'])->path)->toBe('/a/b')
        ->and($factory->fromServerParams(['REMOTE_ADDR' => '192.0.2.1', 'REQUEST_URI' => '?x=1'])->path)->toBe('/');
});

it('fails when there is no usable client address', function (array $server) {
    (new VisitorFactory)->fromServerParams($server);
})->throws(InvalidArgumentException::class)->with([
    'missing' => [[]],
    'garbage' => [['REMOTE_ADDR' => 'localhost']],
    'not a string' => [['REMOTE_ADDR' => ['192.0.2.1']]],
]);

it('ignores forwarding headers from untrusted clients', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8']))->fromServerParams(server([
        'HTTP_X_FORWARDED_FOR' => '1.1.1.1',
    ]));

    expect($visitor->ip)->toBe('203.0.113.10');
});

it('ignores forwarding headers when no proxy is trusted', function () {
    $visitor = (new VisitorFactory)->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '1.1.1.1',
    ]));

    expect($visitor->ip)->toBe('10.0.0.1');
});

it('takes the client from a trusted proxy', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8']))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
    ]));

    expect($visitor->ip)->toBe('198.51.100.7');
});

it('walks a proxy chain right to left and ignores what the client prepended', function () {
    // The client sent "X-Forwarded-For: 1.1.1.1"; the CDN and the load balancer appended.
    $visitor = (new VisitorFactory(['10.0.0.0/8', '192.0.2.0/24']))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 198.51.100.7, 192.0.2.50',
    ]));

    expect($visitor->ip)->toBe('198.51.100.7');
});

it('stops at the last trusted hop when an entry is malformed', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8', '192.0.2.0/24']))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '1.1.1.1, <script>, 192.0.2.50',
    ]));

    expect($visitor->ip)->toBe('192.0.2.50');
});

it('uses the left-most hop when every hop is trusted', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8']))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '10.1.1.1, 10.2.2.2',
    ]));

    expect($visitor->ip)->toBe('10.1.1.1');
});

it('treats an empty forwarding header as absent', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8']))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '',
    ]));

    expect($visitor->ip)->toBe('10.0.0.1');
});

it('strips ports and brackets and handles IPv6 proxies', function () {
    $visitor = (new VisitorFactory(['2001:db8:ffff::/48']))->fromServerParams(server([
        'REMOTE_ADDR' => '2001:db8:ffff::1',
        'HTTP_X_FORWARDED_FOR' => '[2001:db8::7]:4711, 198.51.100.7:8080',
    ]));

    expect($visitor->ip)->toBe('198.51.100.7');

    $visitor = (new VisitorFactory(['2001:db8:ffff::/48']))->fromServerParams(server([
        'REMOTE_ADDR' => '2001:db8:ffff::1',
        'HTTP_X_FORWARDED_FOR' => '[2001:db8::7]:4711',
    ]));

    expect($visitor->ip)->toBe('2001:db8::7');
});

it('reads RFC 7239 Forwarded headers', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8'], 'Forwarded'))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_FORWARDED' => 'for=1.1.1.1, For="[2001:db8:cafe::17]:4711";proto=https, for=10.0.0.2;by=10.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '9.9.9.9',
    ]));

    expect($visitor->ip)->toBe('2001:db8:cafe::17');
});

it('treats a Forwarded element without "for" as malformed', function () {
    $visitor = (new VisitorFactory(['10.0.0.0/8'], 'Forwarded'))->fromServerParams(server([
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_FORWARDED' => 'for=1.1.1.1, proto=https',
    ]));

    expect($visitor->ip)->toBe('10.0.0.1');
});

it('reads single-address headers such as CF-Connecting-IP', function () {
    $visitor = (new VisitorFactory(['173.245.48.0/20'], 'CF-Connecting-IP'))->fromServerParams(server([
        'REMOTE_ADDR' => '173.245.48.5',
        'HTTP_CF_CONNECTING_IP' => '2001:db8::99',
    ]));

    expect($visitor->ip)->toBe('2001:db8::99');
});

it('rejects invalid configuration', function (array $proxies, string $header) {
    new VisitorFactory($proxies, $header);
})->throws(InvalidArgumentException::class)->with([
    'bad proxy' => [['10.0.0.0/33'], 'X-Forwarded-For'],
    'bad header' => [[], "X-Forwarded-For\r\n"],
    'header with a trailing newline' => [[], "X-Forwarded-For\n"],
]);

it('builds a visitor from a PSR-7 request', function () {
    $request = (new ServerRequest('delete', 'https://example.com/api/items/7?x=1', [
        'User-Agent' => 'curl/8',
        'X-Forwarded-For' => ['1.1.1.1', '198.51.100.7'],
        'Cookie' => 'ssjd=1',
    ], null, '1.1', ['REMOTE_ADDR' => '10.0.0.1']));

    $visitor = (new VisitorFactory(['10.0.0.0/8']))->fromServerRequest($request, 'sess-2');

    expect($visitor->ip)->toBe('198.51.100.7')
        ->and($visitor->method)->toBe('DELETE')
        ->and($visitor->path)->toBe('/api/items/7')
        ->and($visitor->userAgent)->toBe('curl/8')
        ->and($visitor->cookie('ssjd'))->toBe('1')
        ->and($visitor->sessionId)->toBe('sess-2');
});

it('ignores spoofed headers on a PSR-7 request from an untrusted client', function () {
    $request = new ServerRequest('GET', '/', ['X-Forwarded-For' => '1.1.1.1'], null, '1.1', ['REMOTE_ADDR' => '203.0.113.10']);

    expect((new VisitorFactory(['10.0.0.0/8']))->fromServerRequest($request)->ip)->toBe('203.0.113.10');
});
