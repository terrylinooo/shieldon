<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Captcha;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\HttpClientException;
use Shieldon\Core\Contracts\FormPoster;

/**
 * A FormPoster on Laravel's HTTP client, so Http::fake() works in tests.
 */
final readonly class HttpFormPoster implements FormPoster
{
    /**
     * @param  int  $timeout  Seconds to wait for the provider; the visitor waits as long.
     */
    public function __construct(private Factory $http, private int $timeout = 5) {}

    public function post(string $url, array $fields): ?array
    {
        try {
            $response = $this->http->asForm()->acceptJson()->timeout($this->timeout)->post($url, $fields);
        } catch (HttpClientException|GuzzleException) {
            return null;
        }

        $data = $response->successful() ? $response->json() : null;

        return is_array($data) ? $data : null;
    }
}
