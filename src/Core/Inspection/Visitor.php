<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use InvalidArgumentException;

/**
 * An immutable snapshot of the request the firewall inspects.
 *
 * Platform adapters build it: the Laravel layer from an Illuminate request,
 * a WordPress plugin from $_SERVER. The core never reads superglobals.
 */
final readonly class Visitor
{
    /**
     * @var array<string, string> Header values keyed by lower-cased name.
     */
    public array $headers;

    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $ip,
        public string $userAgent = '',
        array $headers = [],
        public ?string $sessionId = null,
        public string $method = 'GET',
        public string $path = '/',
    ) {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));
        }

        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Read a cookie from the raw Cookie header.
     *
     * The raw header is used on purpose: framework cookie handling (Laravel
     * decrypts cookies, for instance) must not hide cookies set by scripts.
     * The first occurrence wins; values are returned as sent, not decoded.
     */
    public function cookie(string $name): ?string
    {
        $header = $this->header('cookie');

        if ($header === null || $name === '') {
            return null;
        }

        foreach (explode(';', $header) as $pair) {
            $parts = explode('=', $pair, 2);

            if (count($parts) === 2 && trim($parts[0]) === $name) {
                return trim($parts[1]);
            }
        }

        return null;
    }
}
