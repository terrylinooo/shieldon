<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Shieldon\Core\Contracts\FormPoster;

/**
 * A FormPoster on any PSR-18 HTTP client. Configure the client with a
 * short timeout (a few seconds): the visitor waits for the answer.
 */
final readonly class Psr18FormPoster implements FormPoster
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {}

    public function post(string $url, array $fields): ?array
    {
        $request = $this->requests->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->streams->createStream(http_build_query($fields, '', '&', PHP_QUERY_RFC1738)));

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface) {
            return null;
        }

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            return null;
        }

        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : null;
    }
}
