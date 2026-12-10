<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

/**
 * Posts a form to a CAPTCHA provider's verification endpoint and returns
 * its JSON answer.
 *
 * Core ships Psr18FormPoster for any PSR-18 client; the Laravel layer uses
 * Laravel's HTTP client. An implementation bounds the request with a short
 * timeout: it runs while the visitor waits.
 */
interface FormPoster
{
    /**
     * POST $fields form-encoded to $url. Returns the decoded JSON object,
     * or null when the request fails, the status is not 2xx or the body is
     * not a JSON object.
     *
     * @param  array<string, string>  $fields
     * @return array<array-key, mixed>|null
     */
    public function post(string $url, array $fields): ?array;
}
