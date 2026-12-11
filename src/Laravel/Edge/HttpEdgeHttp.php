<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Edge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use ReflectionClass;
use SensitiveParameter;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\Psr18EdgeHttp;
use Throwable;

/**
 * An EdgeHttp on Laravel's HTTP client, so Core's edge drivers send
 * through it and Http::fake() works in tests.
 *
 * Redirects are not followed: they would carry the credentials to
 * another host. Whatever goes wrong becomes an EdgeSyncFailed without the
 * request in it; the client's own exceptions are dropped, because they
 * may quote the URL or the request (a stray request under
 * Http::preventStrayRequests(), say). An answer longer than
 * Psr18EdgeHttp::MAX_BODY is refused, as the PSR-18 one does.
 */
final readonly class HttpEdgeHttp implements EdgeHttp
{
    /**
     * @param  int  $timeout  Seconds to wait for the provider.
     */
    public function __construct(private Factory $http, private int $timeout = 10) {}

    public function send(string $provider, string $method, string $url, #[SensitiveParameter] array $headers = [], #[SensitiveParameter] string $body = ''): EdgeResponse
    {
        // The body's type goes with the body, so the header is sent once.
        $type = 'application/octet-stream';

        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'content-type') {
                $type = $value;
                unset($headers[$name]);
            }
        }

        $request = $this->http->withoutRedirecting()->timeout($this->timeout)->withHeaders($headers);

        if ($body !== '') {
            $request = $request->withBody($body, $type);
        }

        try {
            $response = $request->send($method, $url);
        } catch (Throwable $e) {
            throw EdgeSyncFailed::unreachable($provider, self::cause($e));
        }

        $text = $response->body();

        if (strlen($text) > Psr18EdgeHttp::MAX_BODY) {
            throw EdgeSyncFailed::unexpected($provider, sprintf('an answer longer than %d bytes', Psr18EdgeHttp::MAX_BODY));
        }

        $answer = [];

        foreach ($response->headers() as $name => $values) {
            $answer[strtolower((string) $name)] = implode(', ', (array) $values);
        }

        return new EdgeResponse($response->status(), $text, $answer);
    }

    /**
     * What went wrong, without the client's message, which may quote the request.
     */
    private static function cause(Throwable $e): string
    {
        $class = new ReflectionClass($e);

        return match (true) {
            $e instanceof ConnectionException => 'network error',
            $class->isAnonymous() => '',
            default => $class->getShortName(),
        };
    }
}
