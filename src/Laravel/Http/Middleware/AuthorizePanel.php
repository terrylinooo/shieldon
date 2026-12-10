<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Lets only the users the "viewShieldon" gate allows reach the admin
 * panel and its API.
 *
 * Define the gate in a service provider to open the panel outside the
 * local environment:
 *
 *     Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
 *
 * A gate whose first parameter is not nullable never allows a guest.
 */
final readonly class AuthorizePanel
{
    public const ABILITY = 'viewShieldon';

    public function __construct(private Gate $gate) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->gate->forUser($request->user())->allows(self::ABILITY)) {
            throw new AccessDeniedHttpException;
        }

        return $next($request);
    }
}
