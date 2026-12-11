<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The REST API's answers: always JSON, never cached, and every error in
 * one shape, whatever raised it (a validation failure, a missing
 * permission, a 404, the rate limit):
 *
 *     {"error": {"code": "invalid", "message": "...", "fields": {...}}}
 *
 * "code" is a word per status (CODES); "fields" comes with 422, the
 * messages by input; "permission" with 403, the one missing, and
 * "approval_required" when the key holds it but its writes need a
 * person's approval (so it only reads here);
 * "refusal" when a hard limit refused a key's ban (BanRefusal);
 * "retry_after" with 429. A server error never shows its exception.
 */
final readonly class ApiResponses
{
    public const CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        413 => 'too_large',
        415 => 'unsupported_media_type',
        422 => 'invalid',
        429 => 'throttled',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Laravel renders an exception as JSON only for a request that asks
        // for it; a script's curl may not.
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response->getStatusCode() >= 400 ? self::error($response) : $response;
    }

    /**
     * $response's status and headers, its body in the API's error shape.
     */
    public static function error(Response $response): JsonResponse
    {
        $status = $response->getStatusCode();
        $body = $response instanceof JsonResponse ? $response->getData(true) : null;
        $body = is_array($body) ? $body : [];
        $message = is_string($body['message'] ?? null) && $body['message'] !== '' ? $body['message'] : (Response::$statusTexts[$status] ?? 'Error');

        $error = [
            'code' => self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'error'),
            'message' => $status >= 500 ? 'Something went wrong on the server.' : $message,
        ];

        if ($status === 422 && is_array($body['errors'] ?? null)) {
            $error['fields'] = $body['errors'];
        }

        if (is_string($body['permission'] ?? null)) {
            $error['permission'] = $body['permission'];
        }

        if (($body['approval_required'] ?? false) === true) {
            $error['approval_required'] = true;
        }

        if (is_string($body['refusal'] ?? null)) {
            $error['refusal'] = $body['refusal'];
        }

        if ($status === 429 && $response->headers->has('Retry-After')) {
            $error['retry_after'] = (int) $response->headers->get('Retry-After');
        }

        $json = new JsonResponse(['error' => $error], $status);
        $json->headers->add($response->headers->all());
        $json->headers->set('Content-Type', 'application/json');
        $json->headers->set('Cache-Control', 'no-store');

        return $json;
    }
}
