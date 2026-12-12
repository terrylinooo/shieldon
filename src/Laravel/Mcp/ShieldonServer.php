<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp;

use Laravel\Mcp\Server;
use Shieldon\Core\Firewall;
use Shieldon\Laravel\Enums\McpTool;

/**
 * Shieldon's MCP server, at {panel.path}/mcp (laravel/mcp's Streamable
 * HTTP transport), for AI agents signed in with an API key. Its tools
 * call the same Core Actions and controllers as the panel and the REST
 * API, under the key's scopes; the write tools go through the
 * guardrails of AgentRequests. See docs/3.x/AGENTS.md.
 */
final class ShieldonServer extends Server
{
    protected string $name = 'Shieldon';

    protected string $version = Firewall::VERSION;

    protected string $instructions = McpTool::INSTRUCTIONS;

    /**
     * The tools, from McpTool: the list the panel shows too.
     */
    protected function boot(): void
    {
        $this->tools = array_map(static fn (McpTool $tool): string => $tool->tool(), McpTool::cases());
    }
}
