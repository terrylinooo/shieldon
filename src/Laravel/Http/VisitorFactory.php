<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Core\Http\VisitorFactory as CoreVisitorFactory;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Laravel\Support\Options;

/**
 * Builds a core Visitor from an Illuminate request.
 *
 * The IP comes from Request::ip(), so the app's TrustProxies settings
 * decide which proxy headers are believed, unless
 * shieldon.trusted_proxies.preset names the edge network the site sits
 * behind (cloudflare, aws, google or azure): then Core's factory reads
 * the edge's own header, and only when the connection comes from the
 * edge's published ranges or the configured proxies.
 */
final readonly class VisitorFactory
{
    public function __construct(private ?CoreVisitorFactory $edge = null) {}

    /**
     * The factory shieldon.trusted_proxies asks for.
     *
     * @param  string  $rangesPath  Where shieldon:edge-ranges writes refreshed ranges, when the config names no other place.
     *
     * @throws InvalidArgumentException when the preset or a proxy is not valid.
     */
    public static function fromConfig(Config $config, string $rangesPath): self
    {
        $options = Options::from($config, 'trusted_proxies');
        $preset = trim((string) $options->nullableString('preset'));

        if ($preset === '') {
            return new self;
        }

        $edge = TrustedEdge::fromName($preset);

        return new self(CoreVisitorFactory::forEdge(
            $edge,
            EdgeRanges::load($edge, self::rangesPath($options, $rangesPath)),
            $options->strings('proxies'),
        ));
    }

    /**
     * shieldon.trusted_proxies.ranges_path, or $default.
     */
    public static function rangesPath(Options $options, string $default): string
    {
        $path = trim((string) $options->nullableString('ranges_path'));

        return $path === '' ? $default : $path;
    }

    public function fromRequest(Request $request): Visitor
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = implode(', ', array_filter($values, 'is_string'));
        }

        $remote = $request->server->get('REMOTE_ADDR');
        $ip = $this->edge === null
            ? $request->ip()
            : $this->edge->clientIpFrom(is_string($remote) ? $remote : '', $headers);

        return new Visitor(
            ip: $ip === null || $ip === '' ? '0.0.0.0' : $ip,
            userAgent: (string) $request->userAgent(),
            headers: $headers,
            sessionId: $request->hasSession() ? $request->session()->getId() : null,
            method: $request->getMethod(),
            path: '/'.ltrim($request->path(), '/'),
        );
    }
}
