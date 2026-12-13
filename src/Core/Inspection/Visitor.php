<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use InvalidArgumentException;
use Shieldon\Core\Http\RequestPath;
use Shieldon\Core\Net\IpAddress;

/**
 * An immutable snapshot of the request the firewall inspects.
 *
 * Platform adapters build it: the Laravel layer from an Illuminate request,
 * a WordPress plugin from $_SERVER. The core never reads superglobals.
 */
final readonly class Visitor
{
    /**
     * The client IP in canonical form (IpAddress::canonical()): IPv6 lower
     * case and compressed, IPv4-mapped IPv6 as plain IPv4. Every spelling of
     * one address therefore counts, matches and logs as the same visitor.
     */
    public string $ip;

    /**
     * @var array<string, string> Header values keyed by lower-cased name.
     */
    public array $headers;

    /**
     * $path as Laravel's router matches it (RequestPath::routed()): its
     * trailing "/" trimmed, then decoded once; a leading "//", "." and
     * ".." segments and encoded "/" left as they are.
     */
    public string $routerPath;

    /**
     * $path resolved (RequestPath::normalize()): decoded once, without
     * "//", "." and ".." segments or a trailing "/", so "/x/../admin" is
     * "/admin". Components compare both readings (Component::matches()).
     */
    public string $normalizedPath;

    /**
     * @param  array<string, string>  $headers
     * @param  string  $path  The path as requested, still percent-encoded, without the query string.
     * @param  string|null  $host  The host the app takes the request for (a trusted proxy's forwarded host, say), without the port; null when the adapter does not say.
     * @param  string|null  $scheme  "http" or "https", as the app sees it; null when the adapter does not say.
     */
    public function __construct(
        string $ip,
        public string $userAgent = '',
        array $headers = [],
        public ?string $sessionId = null,
        public string $method = 'GET',
        public string $path = '/',
        public ?string $host = null,
        public ?string $scheme = null,
    ) {
        $this->ip = IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));

        $this->headers = array_change_key_case($headers, CASE_LOWER);
        $this->routerPath = RequestPath::routed($path);
        $this->normalizedPath = RequestPath::normalize($path);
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
