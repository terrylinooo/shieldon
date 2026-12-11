<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\Psr18EdgeHttp;
use Shieldon\Tests\Core\Fakes\FakeHttpClient;

const EDGE_TOKEN = 'Bearer edge-secret-token-0123456789';

function edgeHttp(FakeHttpClient $client): Psr18EdgeHttp
{
    $factory = new Psr17Factory;

    return new Psr18EdgeHttp($client, $factory, $factory);
}

function edgeFailure(Closure $run): EdgeSyncFailed
{
    try {
        $run();
    } catch (EdgeSyncFailed $e) {
        expect($e->getMessage())->not->toContain('edge-secret-token');

        return $e;
    }

    throw new LogicException('Nothing was thrown.');
}

it('sends the method, headers and body, and returns the answer whatever its status', function () {
    $client = new FakeHttpClient(new Response(409, ['ETag' => 'W/"7"', 'X-Multi' => ['a', 'b']], '{"error":"conflict"}'));

    $response = edgeHttp($client)->send('Azure', 'PUT', 'https://management.azure.com/x?api-version=1', ['Authorization' => EDGE_TOKEN, 'If-Match' => 'W/"6"'], '{"a":1}');

    $request = $client->requests[0];

    expect($request->getMethod())->toBe('PUT')
        ->and((string) $request->getUri())->toBe('https://management.azure.com/x?api-version=1')
        ->and($request->getHeaderLine('Authorization'))->toBe(EDGE_TOKEN)
        ->and($request->getHeaderLine('If-Match'))->toBe('W/"6"')
        ->and((string) $request->getBody())->toBe('{"a":1}')
        ->and($response->status)->toBe(409)
        ->and($response->body)->toBe('{"error":"conflict"}')
        ->and($response->header('etag'))->toBe('W/"7"')
        ->and($response->headers['x-multi'])->toBe('a, b');
});

it('sends no body when there is none', function () {
    $client = new FakeHttpClient(new Response(200, [], 'ok'));

    edgeHttp($client)->send('Cloudflare', 'GET', 'https://api.cloudflare.com/client/v4/x');

    expect((string) $client->requests[0]->getBody())->toBe('');
});

it('reports what kind of client error it was, never its message', function (Throwable $error, string $message) {
    $e = edgeFailure(fn () => edgeHttp(new FakeHttpClient($error))->send('Cloudflare', 'GET', 'https://api.cloudflare.com/', ['Authorization' => EDGE_TOKEN]));

    expect($e->getMessage())->toBe($message);
})->with([
    'network' => [new class('cURL error 6 with '.EDGE_TOKEN) extends RuntimeException implements NetworkExceptionInterface
    {
        public function getRequest(): RequestInterface
        {
            return (new Psr17Factory)->createRequest('GET', '/');
        }
    }, 'Cloudflare could not be reached (network error).'],
    'request' => [new class('Invalid '.EDGE_TOKEN) extends RuntimeException implements RequestExceptionInterface
    {
        public function getRequest(): RequestInterface
        {
            return (new Psr17Factory)->createRequest('GET', '/');
        }
    }, 'Cloudflare could not be reached (request refused by the HTTP client).'],
    'anonymous' => [new class(EDGE_TOKEN) extends RuntimeException implements ClientExceptionInterface {}, 'Cloudflare could not be reached.'],
    'named' => [new LogicException(EDGE_TOKEN), 'Cloudflare could not be reached (LogicException).'],
]);

it('reports a request it cannot build', function () {
    $requests = new class implements RequestFactoryInterface
    {
        public function createRequest(string $method, $uri): RequestInterface
        {
            throw new InvalidArgumentException('Bad URI '.$uri);
        }
    };

    $e = edgeFailure(fn () => (new Psr18EdgeHttp(new FakeHttpClient, $requests, new Psr17Factory))->send('Cloudflare', 'GET', 'https://x/'.EDGE_TOKEN));

    expect($e->getMessage())->toBe('Cloudflare: the request could not be built; check the settings.');
});

it('reads a stream that hands out a few bytes at a time', function () {
    $stream = Mockery::mock(StreamInterface::class);
    $stream->allows('eof')->andReturn(false, false, false);
    $stream->expects('read')->with(Psr18EdgeHttp::MAX_BODY + 1)->andReturn('{"a"');
    $stream->expects('read')->with(Psr18EdgeHttp::MAX_BODY - 3)->andReturn(':1}');
    $stream->expects('read')->with(Psr18EdgeHttp::MAX_BODY - 6)->andReturn('');

    $response = edgeHttp(new FakeHttpClient(new Response(200, [], $stream)))->send('Cloudflare', 'GET', 'https://x/');

    expect($response->body)->toBe('{"a":1}');
});

it('refuses an answer longer than it reads', function () {
    $stream = Mockery::mock(StreamInterface::class);
    $stream->allows('eof')->andReturn(false);
    $stream->expects('read')->andReturn(str_repeat('a', Psr18EdgeHttp::MAX_BODY + 1));

    $e = edgeFailure(fn () => edgeHttp(new FakeHttpClient(new Response(200, [], $stream)))->send('Cloudflare', 'GET', 'https://x/'));

    expect($e->getMessage())->toBe(sprintf('Cloudflare gave an unexpected answer: an answer longer than %d bytes.', Psr18EdgeHttp::MAX_BODY));
});

it('reports an answer it cannot read', function () {
    $stream = Mockery::mock(StreamInterface::class);
    $stream->allows('eof')->andReturn(false);
    $stream->allows('read')->andThrow(new RuntimeException('socket closed'));

    $e = edgeFailure(fn () => edgeHttp(new FakeHttpClient(new Response(200, [], $stream)))->send('Cloudflare', 'GET', 'https://x/'));

    expect($e->getMessage())->toBe('Cloudflare gave an unexpected answer: the answer could not be read.');
});
