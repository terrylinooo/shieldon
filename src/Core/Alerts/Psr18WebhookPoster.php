<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ReflectionClass;
use SensitiveParameter;
use Shieldon\Core\Contracts\WebhookPoster;
use Throwable;

/**
 * A WebhookPoster on any PSR-18 HTTP client.
 *
 * Configure the client with a short timeout (a few seconds): the request
 * that caused the alert waits for the answer. Turn off redirects too
 * (Guzzle: 'allow_redirects' => false): a webhook never redirects, and a
 * client that follows one would post the alert to another host. A
 * redirect then fails as its 3xx status. Whatever goes wrong becomes
 * an AlertFailed without the URL in it; the client's own exception is
 * dropped, because clients often quote the URL they failed to reach. Only
 * its kind is kept: a network error, a refused request, or its class name.
 */
final readonly class Psr18WebhookPoster implements WebhookPoster
{
    /**
     * The most of an error answer read, for the service's explanation.
     */
    public const MAX_ERROR_BODY = 4096;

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
        } catch (Throwable $e) {
            throw AlertFailed::unreachable($channel, self::cause($e));
        }

        $status = $response->getStatusCode();

        if ($status < 200 || $status >= 300) {
            throw AlertFailed::status($channel, $status, self::errorBody($response), $url);
        }
    }

    /**
     * What went wrong, without the client's message, which may quote the URL.
     */
    private static function cause(Throwable $e): string
    {
        return match (true) {
            $e instanceof NetworkExceptionInterface => 'network error',
            $e instanceof RequestExceptionInterface => 'request refused by the HTTP client',
            (new ReflectionClass($e))->isAnonymous() => '',
            default => (new ReflectionClass($e))->getShortName(),
        };
    }

    /**
     * The start of the answer: an error page may be large, and the request
     * that caused the alert is waiting.
     */
    private static function errorBody(ResponseInterface $response): string
    {
        try {
            $stream = $response->getBody();
            $body = '';

            if (! $stream->isReadable()) {
                return '';
            }

            // A stream that is not buffered may hand out a few bytes per read.
            while (strlen($body) < self::MAX_ERROR_BODY && ! $stream->eof()) {
                $chunk = $stream->read(self::MAX_ERROR_BODY - strlen($body));

                if ($chunk === '') {
                    break;
                }

                $body .= $chunk;
            }

            return $body;
        } catch (Throwable) {
            return '';
        }
    }
}
