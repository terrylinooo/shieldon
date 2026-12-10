<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Shieldon\Core\Firewall;
use Shieldon\Laravel\Http\VerdictResponder;
use Shieldon\Laravel\Http\VisitorFactory;
use Symfony\Component\HttpFoundation\Response;

final readonly class FirewallMiddleware
{
    public function __construct(
        private Firewall $firewall,
        private VisitorFactory $visitors,
        private VerdictResponder $responder,
        private Config $config,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->get('shieldon.enabled', true)) {
            return $next($request);
        }

        $verdict = $this->firewall->inspect($this->visitors->fromRequest($request));

        if ($verdict->isAllowed()) {
            return $next($request);
        }

        return $this->responder->respond($request, $verdict);
    }
}
