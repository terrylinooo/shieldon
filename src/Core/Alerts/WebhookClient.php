<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SensitiveParameter;
use Throwable;

/**
 * Posts JSON to a chat service on any PSR-18 client, for the alert senders.
 *
 * Configure the client with a short timeout (a few seconds): the request
 * that caused the alert waits for the answer. Whatever goes wrong becomes
 * an AlertFailed without the URL in it; the client's own exception is
 * dropped, because clients often quote the URL they failed to reach.
 */
final readonly class WebhookClient
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {}

    /**
     * @param  string  $channel  The channel's name for error messages, such as "Slack".
     * @param  array<string, mixed>  $payload
     *
     * @throws AlertFailed when the request cannot be built or sent, or the answer is not 2xx.
     */
    public function post(string $channel, #[SensitiveParameter] string $url, array $payload): void
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        try {
            $request = $this->requests->createRequest('POST', $url)
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Accept', 'application/json')
                ->withBody($this->streams->createStream($body));
        } catch (Throwable) {
            throw AlertFailed::invalidRequest($channel);
        }

        try {
            $status = $this->client->sendRequest($request)->getStatusCode();
        } catch (Throwable) {
            throw AlertFailed::unreachable($channel);
        }

        if ($status < 200 || $status >= 300) {
            throw AlertFailed::status($channel, $status);
        }
    }

    /**
     * @throws InvalidArgumentException when $url is not an https URL with a host; the message leaves the URL out.
     */
    public static function assertHttps(string $what, #[SensitiveParameter] string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            throw new InvalidArgumentException(sprintf('%s must be an https URL.', $what));
        }
    }
}
