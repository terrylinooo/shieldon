<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Http\Panel\Json;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * shieldon.api.v1.*: what the REST API serves itself, rather than
 * through the panel's controllers: the key in use, the OpenAPI document,
 * and a 404 or 405 in the API's shape for any other path or method.
 */
final readonly class KeyController
{
    public function __construct(private PanelAuth $auth, private ApiKeys $keys) {}

    /**
     * GET key: the key in use, so a script can see what it may do.
     */
    public function show(Request $request): JsonResponse
    {
        $actor = $this->auth->actor($request);

        if ($actor?->apiKey === null) {
            throw new UnauthorizedHttpException('Bearer');
        }

        $key = $actor->apiKey;

        return new JsonResponse(['data' => [
            'id' => $key->keyId,
            'name' => $key->name,
            'account' => ['id' => $actor->account?->id, 'username' => $actor->account?->username],
            'scopes' => $key->scopes->toArray(),
            'permissions' => $actor->mustSetUpTwoFactor ? [] : $actor->permissions->toArray(),
            'allowed_ips' => $key->allowedIps,
            'rate_limit' => $this->keys->rateLimit($key),
            'requires_approval' => $key->requiresApproval,
            'bans_per_hour' => $this->keys->bansPerHour($key),
            'expires_at' => Json::timestamp($key->expiresAt),
            'created_at' => Json::timestamp($key->createdAt),
        ]]);
    }

    /**
     * GET openapi.json, with this site's URL of the API as its server.
     */
    public function openApi(Request $request): JsonResponse
    {
        return new JsonResponse(
            OpenApi::document(rtrim($request->root(), '/').'/'.trim(str_replace('/openapi.json', '', $request->path()), '/')),
            200,
            [],
            JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Any other path under the API, or another method: a path that
     * another method's route takes answers 405 with those methods in
     * "Allow", any other a 404.
     */
    public function missing(Request $request, Router $router): JsonResponse
    {
        $allowed = [];

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            if ($method === $request->getMethod()) {
                continue;
            }

            $route = $router->getRoutes()->match(Request::create($request->getUri(), $method));

            if ($route->getName() !== 'shieldon.api.v1.missing') {
                $allowed[] = $method;
            }
        }

        if ($allowed !== []) {
            return new JsonResponse(['message' => sprintf('This endpoint takes %s.', implode(', ', $allowed))], 405, ['Allow' => implode(', ', $allowed)]);
        }

        return new JsonResponse(['message' => 'There is no such endpoint; see openapi.json.'], 404);
    }
}
