<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * A PSR-18 client that keeps every request and gives one canned answer.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    public function __construct(private ResponseInterface|Throwable $answer = new Response(200)) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        if ($this->answer instanceof Throwable) {
            throw $this->answer;
        }

        return $this->answer;
    }

    /**
     * The JSON body of the last request.
     *
     * @return array<array-key, mixed>
     */
    public function lastJson(): array
    {
        $request = $this->requests[array_key_last($this->requests) ?? 0];
        $json = json_decode((string) $request->getBody(), true);

        return is_array($json) ? $json : [];
    }
}
