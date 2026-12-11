<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ReflectionClass;
use SensitiveParameter;
use Shieldon\Core\Contracts\EdgeHttp;
use Throwable;

/**
 * An EdgeHttp on any PSR-18 HTTP client.
 *
 * Configure the client with a timeout (ten seconds or so; a sync runs off
 * the request path) and without redirects (Guzzle: 'allow_redirects' =>
 * false), so the credentials never follow one to another host. Whatever
 * goes wrong becomes an EdgeSyncFailed without the headers in it; the
 * client's own exception is dropped, because clients may quote the
 * request. Only its kind is kept.
 */
final readonly class Psr18EdgeHttp implements EdgeHttp
{
    /**
     * The most of an answer read. A page of a provider's list is far
     * smaller; anything longer is refused rather than kept in memory.
     */
    public const MAX_BODY = 16 * 1024 * 1024;

    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {}

    public function send(string $provider, string $method, string $url, #[SensitiveParameter] array $headers = [], #[SensitiveParameter] string $body = ''): EdgeResponse
    {
        try {
            $request = $this->requests->createRequest($method, $url);

            foreach ($headers as $name => $value) {
                $request = $request->withHeader($name, $value);
            }

            if ($body !== '') {
                $request = $request->withBody($this->streams->createStream($body));
            }
        } catch (Throwable) {
            throw EdgeSyncFailed::invalidRequest($provider);
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (Throwable $e) {
            throw EdgeSyncFailed::unreachable($provider, self::cause($e));
        }

        $headers = [];

        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }

        return new EdgeResponse($response->getStatusCode(), self::body($provider, $response), $headers);
    }

    /**
     * What went wrong, without the client's message, which may quote the request.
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
     * @throws EdgeSyncFailed when the answer cannot be read or is longer than MAX_BODY.
     */
    private static function body(string $provider, ResponseInterface $response): string
    {
        try {
            $stream = $response->getBody();
            $body = '';

            // A stream that is not buffered may hand out a few bytes per read.
            while (! $stream->eof() && strlen($body) <= self::MAX_BODY) {
                $chunk = $stream->read(self::MAX_BODY + 1 - strlen($body));

                if ($chunk === '') {
                    break;
                }

                $body .= $chunk;
            }
        } catch (Throwable) {
            throw EdgeSyncFailed::unexpected($provider, 'the answer could not be read');
        }

        if (strlen($body) > self::MAX_BODY) {
            throw EdgeSyncFailed::unexpected($provider, sprintf('an answer longer than %d bytes', self::MAX_BODY));
        }

        return $body;
    }
}
