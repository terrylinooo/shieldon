<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Laravel\Agents\AgentRefused;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\PermissionDenied;
use Shieldon\Laravel\Enums\McpTool;

/**
 * A tool of Shieldon's MCP server, one of McpTool, whose value is its
 * $name; its title, description and input schema are McpTool's too, so
 * the panel's API docs show what the server serves. Like a REST API endpoint, it needs the permissions McpTool
 * names and checks them with PanelAuth::authorize() on the key's actor
 * before it calls anything; a tool the key lacks a permission for is not
 * even listed. Its answer is structured JSON; a
 * refusal is a tool error with a message the agent can act on, never an
 * exception's text.
 */
abstract class ShieldonTool extends Tool
{
    public function title(): string
    {
        return McpTool::from($this->name)->title();
    }

    public function description(): string
    {
        return McpTool::from($this->name)->description();
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return McpTool::from($this->name)->schema($schema);
    }

    /**
     * The permissions the key must hold, as McpTool names them.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return McpTool::from($this->name)->permissions();
    }

    /**
     * What the tool answers, given its arguments, on the key's request.
     *
     * @param  array<array-key, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws ValidationException|AgentRefused|PermissionDenied
     */
    abstract protected function answer(array $arguments, Request $request): array;

    /**
     * Listed only for a key that may use it.
     */
    public function shouldRegister(PanelAuth $auth, Request $request): bool
    {
        $actor = $auth->actor($request);

        foreach ($this->permissions() as $permission) {
            if ($actor === null || ! $actor->can($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Called by laravel/mcp. A validation failure is left to it, which
     * answers with the messages.
     */
    public function handle(McpRequest $mcp, Request $request, PanelAuth $auth): Response|ResponseFactory
    {
        try {
            foreach ($this->permissions() as $permission) {
                $auth->authorize($request, $permission);
            }

            return Response::structured($this->answer($mcp->all(), $request));
        } catch (PermissionDenied $e) {
            return Response::error(sprintf('This key may not do this: it needs the "%s" scope.', $e->permission));
        } catch (AgentRefused $e) {
            return Response::error($e->getMessage());
        }
    }

    /**
     * The "ip" argument, canonical.
     *
     * @param  array<array-key, mixed>  $arguments
     *
     * @throws ValidationException
     */
    protected static function ip(array $arguments): string
    {
        $given = $arguments['ip'] ?? null;

        if (! is_string($given) || trim($given) === '') {
            throw ValidationException::withMessages(['ip' => 'Give the IP address as "ip".']);
        }

        return IpAddress::canonical(trim($given))
            ?? throw ValidationException::withMessages(['ip' => sprintf('"%s" is not a valid IP address.', $given)]);
    }

    /**
     * What a panel controller answered, to hand on as it is: the agent
     * reads what the panel and the REST API read.
     *
     * @return array<string, mixed>
     */
    protected static function data(JsonResponse $response): array
    {
        $data = $response->getData(true);

        /** @var array<string, mixed> */
        return is_array($data) ? $data : [];
    }

    /**
     * $arguments as the query of a GET request, for a panel controller:
     * only the $keys it reads, and only plain values.
     *
     * @param  array<array-key, mixed>  $arguments
     * @param  list<string>  $keys
     */
    protected static function query(array $arguments, array $keys): Request
    {
        $query = [];

        foreach ($keys as $key) {
            if (isset($arguments[$key]) && is_scalar($arguments[$key])) {
                $query[$key] = is_bool($arguments[$key]) ? (int) $arguments[$key] : $arguments[$key];
            }
        }

        return Request::create('/', 'GET', $query);
    }
}
