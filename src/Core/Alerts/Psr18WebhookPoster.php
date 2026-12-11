<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SensitiveParameter;
use Shieldon\Core\Contracts\WebhookPoster;
use Throwable;

/**
 * A WebhookPoster on any PSR-18 HTTP client.
 *
 * Configure the client with a short timeout (a few seconds): the request
 * that caused the alert waits for the answer. Whatever goes wrong becomes
 * an AlertFailed without the URL in it; the client's own exception is
 * dropped, because clients often quote the URL they failed to reach.
 */
final readonly class Psr18WebhookPoster implements WebhookPoster
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {}

    public function post(string $channel, #[SensitiveParameter] string $url, array $payload): void
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            $request = $this->requests->createRequest('POST', $url)
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Accept', 'application/json')
                ->withBody($this->streams->createStream($body));
        } catch (Throwable) {
            throw AlertFailed::invalidRequest($channel);
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (Throwable) {
            throw AlertFailed::unreachable($channel);
        }

        $status = $response->getStatusCode();

        if ($status < 200 || $status >= 300) {
            // PSR-7: casting a stream to a string never throws.
            throw AlertFailed::status($channel, $status, (string) $response->getBody(), $url);
        }
    }
}
