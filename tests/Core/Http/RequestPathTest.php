<?php

declare(strict_types=1);

use Shieldon\Core\Http\RequestPath;
use Shieldon\Core\Inspection\Visitor;

it('gives the path the application routes', function (string $path, string $route) {
    expect(RequestPath::normalize($path))->toBe($route)
        ->and((new Visitor('192.0.2.1', path: $path))->normalizedPath)->toBe($route);
})->with([
    'as it is' => ['/admin/users', '/admin/users'],
    'the root' => ['/', '/'],
    'empty' => ['', '/'],
    'percent-encoded' => ['/%61dmin', '/admin'],
    'decoded once only' => ['/%2561dmin', '/%61dmin'],
    'an encoded slash' => ['/admin%2Fusers', '/admin/users'],
    'doubled slashes' => ['//admin///users', '/admin/users'],
    'a dot segment' => ['/./admin/.', '/admin'],
    'a parent segment' => ['/x/../admin', '/admin'],
    'an encoded parent segment' => ['/x/%2E%2E/admin', '/admin'],
    'never above the root' => ['/../../admin', '/admin'],
    'a trailing slash' => ['/admin/', '/admin'],
    'a query string' => ['/admin?x=/y', '/admin'],
    'a fragment' => ['/admin#top', '/admin'],
    'an encoded question mark stays' => ['/a%3Fb', '/a?b'],
    'a space' => ['/my%20page', '/my page'],
    'a lone percent sign' => ['/100%', '/100%'],
]);

it('gives the path the router matches, with "//", "." and ".." left in', function (string $path, string $routed) {
    expect(RequestPath::routed($path))->toBe($routed)
        ->and((new Visitor('192.0.2.1', path: $path))->routerPath)->toBe($routed);
})->with([
    'as it is' => ['/admin/users', '/admin/users'],
    'the root' => ['/', '/'],
    'empty' => ['', '/'],
    'percent-encoded' => ['/%61dmin', '/admin'],
    'decoded once only' => ['/%2561dmin', '/%61dmin'],
    'the trailing slash trimmed' => ['/admin/', '/admin'],
    'every trailing slash trimmed' => ['/admin//', '/admin'],
    'a leading doubled slash kept' => ['//admin', '//admin'],
    'an encoded trailing slash kept' => ['/admin%2F', '/admin/'],
    'an encoded leading slash kept' => ['/%2Fadmin', '//admin'],
    'inner doubled slashes kept' => ['/admin//users', '/admin//users'],
    'a dot segment kept' => ['/webhooks/./x', '/webhooks/./x'],
    'a parent segment kept' => ['/x/../admin', '/x/../admin'],
    'an encoded parent segment decoded, kept' => ['/x/%2E%2E/admin', '/x/../admin'],
    'a query string' => ['/admin/?x=/y', '/admin'],
]);

it('keeps the path as requested next to both readings', function () {
    $visitor = new Visitor('192.0.2.1', path: '/x/../%61dmin/');

    expect($visitor->path)->toBe('/x/../%61dmin/')
        ->and($visitor->routerPath)->toBe('/x/../admin')
        ->and($visitor->normalizedPath)->toBe('/admin');
});
