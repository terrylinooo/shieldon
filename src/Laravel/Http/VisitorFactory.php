<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\ProxyRanges;
use Shieldon\Core\Http\VisitorFactory as CoreVisitorFactory;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Laravel\Support\Options;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

/**
 * Builds a core Visitor from an Illuminate request.
 *
 * The IP comes from Request::ip(), so the app's TrustProxies settings
 * decide which proxy headers are believed, unless
 * shieldon.trusted_proxies.preset names the edge network the site sits
 * behind (cloudflare, aws, google or azure): then Core's factory reads
 * the edge's own header, and only when the connection comes from the
 * edge's published ranges or the configured proxies. The ranges come
 * from EdgeRangesStore, which every server shares; a long-running worker
 * picks up a refresh within EdgeRangesStore::MEMORY_SECONDS.
 */
final class VisitorFactory
{
    private ?CoreVisitorFactory $edge = null;

    private ?ProxyRanges $builtFrom = null;

    /**
     * Without $preset (or $ranges), the client IP is left to TrustProxies.
     *
     * @param  list<string>  $proxies
     *
     * @throws InvalidArgumentException when a proxy is not valid.
     */
    public function __construct(
        private readonly ?TrustedEdge $preset = null,
        private readonly ?EdgeRangesStore $ranges = null,
        private readonly array $proxies = [],
    ) {
        $this->edgeFactory();
    }

    /**
     * The factory shieldon.trusted_proxies asks for.
     *
     * @throws InvalidArgumentException when the preset or a proxy is not valid.
     */
    public static function fromConfig(Config $config, EdgeRangesStore $ranges): self
    {
        $options = Options::from($config, 'trusted_proxies');
        $preset = trim((string) $options->nullableString('preset'));

        if ($preset === '') {
            return new self;
        }

        return new self(TrustedEdge::fromName($preset), $ranges, $options->strings('proxies'));
    }

    public function fromRequest(Request $request): Visitor
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = implode(', ', array_filter($values, 'is_string'));
        }

        $remote = $request->server->get('REMOTE_ADDR');
        $edge = $this->edgeFactory();
        $ip = $edge === null
            ? $request->ip()
            : $edge->clientIpFrom(is_string($remote) ? $remote : '', $headers);

        return new Visitor(
            ip: $ip === null || $ip === '' ? '0.0.0.0' : $ip,
            userAgent: (string) $request->userAgent(),
            headers: $headers,
            sessionId: $request->hasSession() ? $request->session()->getId() : null,
            method: $request->getMethod(),
            // Raw, as the router reads it: RequestPath derives both readings.
            path: $request->getPathInfo(),
            // As the router matches domain and secure routes: past the trusted proxies.
            host: self::hostOf($request),
            scheme: $request->getScheme(),
        );
    }

    /**
     * The host the router sees, or null for one Symfony refuses (not a
     * host name, or not one of the app's trusted hosts): the request is
     * still inspected and logged, the scanner probes taking no route of
     * the app to serve it (RouterPaths cannot place it).
     */
    private static function hostOf(Request $request): ?string
    {
        try {
            return $request->getHost();
        } catch (SuspiciousOperationException) {
            return null;
        }
    }

    /**
     * Core's factory for the preset, built again when the ranges in force
     * change.
     */
    private function edgeFactory(): ?CoreVisitorFactory
    {
        if ($this->preset === null || $this->ranges === null) {
            return null;
        }

        $ranges = $this->ranges->ranges($this->preset);

        if ($this->edge === null || $ranges !== $this->builtFrom) {
            $this->edge = CoreVisitorFactory::forEdge($this->preset, $ranges, $this->proxies);
            $this->builtFrom = $ranges;
        }

        return $this->edge;
    }
}
