<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Verdict;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a blocking verdict into an HTTP response.
 *
 * The HTML pages (captcha, rejection, queue) arrive in a later phase as
 * publishable Blade views; for now every client gets a plain response.
 */
final class VerdictResponder
{
    public function respond(Request $request, Verdict $verdict): Response
    {
        $status = match ($verdict->action) {
            Action::Queue => Response::HTTP_SERVICE_UNAVAILABLE,
            Action::Allow, Action::Deny, Action::Challenge => Response::HTTP_FORBIDDEN,
        };

        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => Response::$statusTexts[$status],
                'action' => $verdict->action->value,
                'reason' => $verdict->reason?->value,
            ], $status);
        }

        return new Response(Response::$statusTexts[$status], $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
