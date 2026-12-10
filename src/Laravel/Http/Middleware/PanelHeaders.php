<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forbids every page of the admin panel and its API from being framed.
 *
 * Its actions take two clicks at fixed places (Lift then Confirm, "use the
 * config value" then Save), so another site could otherwise load the panel
 * in an invisible frame and trick a signed-in administrator into clicking
 * them; the CSRF token does not stop that, since the request comes from
 * the panel itself. The CSP header is added next to any policy the app
 * sends: a browser enforces every policy it receives.
 */
final readonly class PanelHeaders
{
    public const FRAME_ANCESTORS = "frame-ancestors 'none'";

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', self::FRAME_ANCESTORS, false);

        return $response;
    }
}
