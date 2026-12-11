<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Shieldon\Laravel\Auth\PanelAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a panel endpoint to whoever lacks its permission
 * ("resource:action"), checked on the server for every request; the
 * panel only hides what is not allowed. Runs after AuthorizePanel; the
 * check itself is PanelAuth::authorize(), shared with the controllers.
 */
final readonly class RequirePermission
{
    public function __construct(private PanelAuth $auth) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $this->auth->authorize($request, $permission);

        return $next($request);
    }
}
