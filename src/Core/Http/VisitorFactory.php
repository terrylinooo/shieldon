<?php

declare(strict_types=1);

namespace Shieldon\Core\Http;

use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpSet;

/**
 * Builds a Visitor from PHP's globals or from a PSR-7 server request.
 *
 * The client IP is REMOTE_ADDR unless REMOTE_ADDR is one of the trusted
 * proxies. Only then is the forwarding header read, from right to left:
 * trusted proxies are skipped and the first address that is not one is
 * the client. A malformed entry stops the walk at the last trusted hop, so
 * a forged header can never inject an address. If every hop is trusted,
 * the left-most one is the client.
 *
 * Supported headers: X-Forwarded-For (the default), RFC 7239 Forwarded, and
 * any single-address header such as CF-Connecting-IP or X-Real-IP.
 *
 * forEdge() sets it up for a site behind Cloudflare, CloudFront, Google's
 * load balancer or Azure Front Door, with their published ranges.
 */
final readonly class VisitorFactory
{
    private IpSet $trustedProxies;

    private IpSet $appendingProxies;

    private string $forwardedHeader;

    /**
     * The most entries $trailingHops may skip.
     */
    public const MAX_TRAILING_HOPS = 10;

    /**
     * @param  iterable<string>  $trustedProxies  Proxy addresses and CIDR ranges.
     * @param  int  $trailingHops  Entries the proxies in $appendingProxies append to the header after the address they received the request from (Google's load balancer appends its own address after the client's): skipped when the walk passes such a proxy.
     * @param  iterable<string>  $appendingProxies  The proxies that append $trailingHops entries, among the trusted ones; all of them when empty.
     *
     * @throws InvalidArgumentException when a proxy entry, the header name or $trailingHops is invalid.
     */
    public function __construct(iterable $trustedProxies = [], string $forwardedHeader = 'X-Forwarded-For', private int $trailingHops = 0, iterable $appendingProxies = [])
    {
        if (preg_match('/^[A-Za-z0-9-]+\z/', $forwardedHeader) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid header name.', $forwardedHeader));
        }

        if ($trailingHops < 0 || $trailingHops > self::MAX_TRAILING_HOPS) {
            throw new InvalidArgumentException(sprintf('The trailing hops must be between 0 and %d, %d given.', self::MAX_TRAILING_HOPS, $trailingHops));
        }

        $this->trustedProxies = IpSet::from($trustedProxies);
        $appending = IpSet::from($appendingProxies);
        $this->appendingProxies = $appending->isEmpty() ? $this->trustedProxies : $appending;
        $this->forwardedHeader = strtolower($forwardedHeader);
    }

    /**
     * A factory for a site behind $edge: its ranges (EdgeRanges::load())
     * and $proxies (your own load balancer, say) are trusted, and the
     * client's address is read from the edge's header.
     *
     * @param  iterable<string>  $proxies  More proxy addresses and CIDR ranges, such as the subnet of a load balancer between the edge and the server.
     *
     * @throws InvalidArgumentException when a proxy entry is invalid.
     */
    public static function forEdge(TrustedEdge $edge, ?ProxyRanges $ranges = null, iterable $proxies = []): self
    {
        $ranges ??= EdgeRanges::load($edge);
        $trusted = $ranges->ranges;

        foreach ($proxies as $proxy) {
            $trusted[] = $proxy;
        }

        return new self($trusted, $edge->header(), $edge->trailingHops(), $ranges->ranges);
    }

    /**
     * The client's address for a request that came from $remoteAddr with
     * $headers (lower-case names), as the Visitor would hold it.
     *
     * @param  array<string, string>  $headers
     */
    public function clientIpFrom(string $remoteAddr, array $headers): string
    {
        return $this->clientIp(trim($remoteAddr), $headers[$this->forwardedHeader] ?? null);
    }

    /**
     * Build the Visitor for the current request from $_SERVER.
     *
     * The session id is the native PHP session's, when one is active.
     *
     * @throws InvalidArgumentException when REMOTE_ADDR is missing or invalid (CLI, misconfigured server).
     */
    public function fromGlobals(): Visitor
    {
        $sessionId = session_status() === PHP_SESSION_ACTIVE ? session_id() : false;

        return $this->fromServerParams($_SERVER, is_string($sessionId) && $sessionId !== '' ? $sessionId : null);
    }

    /**
     * Build a Visitor from a $_SERVER-shaped array.
     *
     * @param  array<array-key, mixed>  $server
     *
     * @throws InvalidArgumentException when REMOTE_ADDR is missing or invalid.
     */
    public function fromServerParams(array $server, ?string $sessionId = null): Visitor
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (! is_string($key) || ! is_string($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headers[strtolower(str_replace('_', '-', $key))] = $value;
            }
        }

        $uri = self::string($server, 'REQUEST_URI');

        return $this->build(
            self::string($server, 'REMOTE_ADDR'),
            $headers,
            $sessionId,
            self::string($server, 'REQUEST_METHOD'),
            self::path($uri),
        );
    }

    /**
     * Build a Visitor from a PSR-7 server request.
     *
     * REMOTE_ADDR comes from the request's server params.
     *
     * @throws InvalidArgumentException when REMOTE_ADDR is missing or invalid.
     */
    public function fromServerRequest(ServerRequestInterface $request, ?string $sessionId = null): Visitor
    {
        $headers = [];

        foreach ($request->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }

        return $this->build(
            self::string($request->getServerParams(), 'REMOTE_ADDR'),
            $headers,
            $sessionId,
            $request->getMethod(),
            $request->getUri()->getPath(),
        );
    }

    /**
     * @param  array<string, string>  $headers  Lower-cased names.
     */
    private function build(string $remoteAddr, array $headers, ?string $sessionId, string $method, string $path): Visitor
    {
        return new Visitor(
            ip: $this->clientIpFrom($remoteAddr, $headers),
            userAgent: $headers['user-agent'] ?? '',
            headers: $headers,
            sessionId: $sessionId,
            method: $method === '' ? 'GET' : strtoupper($method),
            path: $path === '' ? '/' : (str_starts_with($path, '/') ? $path : '/'.$path),
        );
    }

    private function clientIp(string $remoteAddr, ?string $forwarded): string
    {
        if ($forwarded === null || ! $this->trustedProxies->contains($remoteAddr)) {
            return $remoteAddr;
        }

        $client = $remoteAddr;
        $hops = array_reverse($this->hops($forwarded));
        $i = 0;

        while (true) {
            // The proxy that sent the request on appended entries of its
            // own after the address it received it from.
            if ($this->trailingHops > 0 && $this->appendingProxies->contains($client)) {
                $i += $this->trailingHops;
            }

            $hop = $hops[$i++] ?? null;

            if ($hop === null) {
                return $client;
            }

            $client = $hop;

            if (! $this->trustedProxies->contains($hop)) {
                return $hop;
            }
        }
    }

    /**
     * The addresses in a forwarding header, left to right; null marks an
     * entry that is not a valid address.
     *
     * @return list<string|null>
     */
    private function hops(string $value): array
    {
        $hops = [];

        foreach (explode(',', $value) as $element) {
            $element = trim($element);

            if ($this->forwardedHeader === 'forwarded') {
                $element = self::forwardedFor($element);
            }

            $hops[] = $element === null ? null : self::address($element);
        }

        return $hops;
    }

    /**
     * The `for` parameter of one RFC 7239 element, unquoted.
     */
    private static function forwardedFor(string $element): ?string
    {
        foreach (explode(';', $element) as $pair) {
            $parts = explode('=', $pair, 2);

            if (count($parts) === 2 && strtolower(trim($parts[0])) === 'for') {
                return trim(trim($parts[1]), '"');
            }
        }

        return null;
    }

    /**
     * A bare IP address from "192.0.2.1", "192.0.2.1:8080", "2001:db8::1"
     * or "[2001:db8::1]:8080", or null.
     */
    private static function address(string $value): ?string
    {
        if (preg_match('/^\[([^\]]+)\](?::\d+)?\z/', $value, $matches) === 1) {
            $value = $matches[1];
        } elseif (preg_match('/^([0-9.]+):\d+\z/', $value, $matches) === 1) {
            $value = $matches[1];
        }

        return filter_var($value, FILTER_VALIDATE_IP) === false ? null : $value;
    }

    private static function path(string $uri): string
    {
        $path = explode('?', explode('#', $uri, 2)[0], 2)[0];

        if ($path !== '' && ! str_starts_with($path, '/')) {
            // Absolute-form request target: http://example.com/path
            $parsed = parse_url($path, PHP_URL_PATH);
            $path = is_string($parsed) ? $parsed : '/';
        }

        return $path;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function string(array $values, string $key): string
    {
        $value = $values[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
