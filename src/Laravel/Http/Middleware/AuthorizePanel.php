<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Lets only someone signed in reach the admin panel and its API (see
 * PanelAuth): one of the panel's own accounts, or in gate mode a user of
 * the app the "viewShieldon" gate allows.
 *
 * A guest gets 401 JSON from the API and the login page for a page; in
 * gate mode, 403 (put the app's "auth" middleware in front to send
 * guests to its login page). An account that must set up two-factor
 * authentication first reaches only the routes marked "setup".
 */
final readonly class AuthorizePanel
{
    public const ABILITY = PanelAuth::ABILITY;

    public const SETUP = 'setup';

    public function __construct(private PanelAuth $auth, private UrlGenerator $urls) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $allow = ''): Response
    {
        $actor = $this->auth->actor($request);

        if ($actor === null) {
            if ($this->auth->mode() === PanelAuthMode::Gate) {
                throw new AccessDeniedHttpException;
            }

            return $request->expectsJson()
                ? new JsonResponse(['message' => 'Unauthenticated.', 'reason' => 'unauthenticated'], 401)
                : new RedirectResponse($this->urls->route('shieldon.panel.login'));
        }

        if ($actor->mustSetUpTwoFactor && $allow !== self::SETUP && $request->expectsJson()) {
            return new JsonResponse([
                'message' => 'Set up two-factor authentication first.',
                'reason' => 'two_factor_setup',
            ], 403);
        }

        return $next($request);
    }
}
