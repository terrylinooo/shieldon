<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Http\JsonResponse;
use Shieldon\Laravel\Agents\McpCatalog;
use Shieldon\Laravel\Http\Api\ApiEndpoint;
use Shieldon\Laravel\Http\Api\OpenApi;

/**
 * shieldon.panel.api.docs.*: the panel's API docs, for a person signed in
 * to an account that may see the API keys (api_keys:view). The REST API
 * serves its OpenAPI document only to a key; this serves the same
 * document, from the same OpenApi::document(), to the panel's session.
 * Neither holds a secret.
 */
final readonly class ApiDocsController
{
    public function __construct(private ApiEndpoint $api, private McpCatalog $mcp) {}

    /**
     * GET docs: where the REST API is and whether it is there, and the MCP
     * server with its tools, from the server's own definitions.
     */
    public function show(): JsonResponse
    {
        return new JsonResponse([
            'api' => [
                'status' => $this->api->status()->value,
                'url' => $this->api->url(),
                'version' => OpenApi::VERSION,
            ],
            'mcp' => $this->mcp->toArray(),
        ], 200, [], JSON_UNESCAPED_SLASHES);
    }

    /**
     * GET docs/openapi.json: the REST API's OpenAPI document with this
     * install's URL of the API as its server, formatted as the copy in
     * docs/3.x/openapi.json is, so the panel can offer it as a download.
     */
    public function openApi(): JsonResponse
    {
        return new JsonResponse(
            OpenApi::document($this->api->url()),
            200,
            [],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
