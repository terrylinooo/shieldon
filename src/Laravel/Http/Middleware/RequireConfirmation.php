<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shieldon\Laravel\Auth\PanelAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sudo mode: a sensitive change (accounts and permissions, two-factor
 * authentication, the edge credentials) needs the password or a code
 * given within the last 15 minutes. Otherwise it answers 423, as
 * Laravel's password confirmation does; the panel asks for the password
 * and sends the change again.
 */
final readonly class RequireConfirmation
{
    public function __construct(private PanelAuth $auth) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->auth->confirmed($request)) {
            return self::refuse();
        }

        return $next($request);
    }

    public static function refuse(): JsonResponse
    {
        return new JsonResponse(['message' => 'Confirm your password to continue.', 'reason' => 'confirm'], 423);
    }
}
