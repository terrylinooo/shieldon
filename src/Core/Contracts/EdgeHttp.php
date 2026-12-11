<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use SensitiveParameter;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSyncFailed;

/**
 * Sends one request to an edge firewall's API, for the edge drivers.
 *
 * Core ships Psr18EdgeHttp for any PSR-18 client; a framework layer may
 * send through its own HTTP client and reuse the drivers as they are. An
 * implementation bounds the request with a timeout, never follows
 * redirects (they would carry the credentials to another host), and never
 * lets the headers or the body, which hold the credentials, into what it throws:
 * build failures with EdgeSyncFailed's factories.
 */
interface EdgeHttp
{
    /**
     * @param  string  $provider  The service, for error messages, such as "Cloudflare".
     * @param  array<string, string>  $headers  Hold the credentials; a secret.
     * @param  string  $body  May hold credentials too (a sign-in); a secret.
     * @return EdgeResponse whatever its status: the driver reads the provider's errors.
     *
     * @throws EdgeSyncFailed when the request cannot be built or sent.
     */
    public function send(string $provider, string $method, string $url, #[SensitiveParameter] array $headers = [], #[SensitiveParameter] string $body = ''): EdgeResponse;
}
