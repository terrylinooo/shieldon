<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Controllers;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The routes of the honeypot's decoy URLs (TrapRoutes).
 *
 * The firewall middleware on these routes denies and bans the client
 * before this runs. A client it lets through (an allowed address, a
 * verified crawler, or any client while the stage is switched off) gets
 * the app's own "not found", as if there were no route.
 */
final readonly class HoneypotController
{
    public function __invoke(): never
    {
        throw new NotFoundHttpException;
    }
}
