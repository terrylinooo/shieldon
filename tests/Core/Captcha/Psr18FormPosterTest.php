<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Shieldon\Core\Captcha\Psr18FormPoster;

function formClient(ResponseInterface|Throwable $answer): ClientInterface
{
    return new class($answer) implements ClientInterface
    {
        public ?RequestInterface $request = null;

        public function __construct(private ResponseInterface|Throwable $answer) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $this->request = $request;

            if ($this->answer instanceof Throwable) {
                throw $this->answer;
            }

            return $this->answer;
        }
    };
}

it('posts the fields form-encoded and decodes the JSON answer', function () {
    $client = formClient(new Response(200, [], '{"success":true,"score":0.9}'));
    $factory = new Psr17Factory;

    $answer = (new Psr18FormPoster($client, $factory, $factory))->post('https://example.com/verify', ['secret' => 's&t', 'response' => 'a b']);

    expect($answer)->toBe(['success' => true, 'score' => 0.9])
        ->and($client->request?->getMethod())->toBe('POST')
        ->and((string) $client->request?->getUri())->toBe('https://example.com/verify')
        ->and($client->request?->getHeaderLine('Content-Type'))->toBe('application/x-www-form-urlencoded')
        ->and((string) $client->request?->getBody())->toBe('secret=s%26t&response=a+b');
});

it('returns null for errors, other statuses and bodies that are not JSON objects', function (ResponseInterface|Throwable $answer) {
    $factory = new Psr17Factory;

    expect((new Psr18FormPoster(formClient($answer), $factory, $factory))->post('https://example.com/verify', []))->toBeNull();
})->with([
    'server error' => [new Response(500, [], '{"success":true}')],
    'redirect' => [new Response(302, [], '{"success":true}')],
    'not JSON' => [new Response(200, [], '<html>')],
    'JSON scalar' => [new Response(200, [], 'true')],
    'network error' => [new class('timed out') extends RuntimeException implements ClientExceptionInterface {}],
]);
