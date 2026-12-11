<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The routes of the panel's own accounts (login, Account, Users): not
 * found in gate mode, where the app keeps its users.
 */
final readonly class RequireAccounts
{
    public function __construct(private PanelAuth $auth) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->auth->mode() === PanelAuthMode::Gate) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
