<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Closure;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\EdgeResponse;

/**
 * An EdgeHttp that answers with a closure, given the method and URL, and
 * keeps every request.
 */
final class ScriptedEdgeHttp implements EdgeHttp
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    /**
     * @param  Closure(string, string): EdgeResponse  $answer
     */
    public function __construct(private Closure $answer) {}

    public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        return ($this->answer)($method, $url);
    }
}
