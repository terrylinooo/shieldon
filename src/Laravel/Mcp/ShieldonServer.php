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

    protected string $instructions = <<<'MARKDOWN'
        Shieldon is the web application firewall of this site. Use these tools to see what it
        blocks and why, and, when the key allows, to ban or unban an address or push the bans to
        the edge firewalls.

        - Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
        - Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
          would do without doing it. Use it before a real call, and give a "note" saying why.
        - Some keys need a person's approval for every write: the answer is then "pending", and
          nothing happens until someone approves it in the panel. Do not ask again.
        - Some addresses can never be banned with a key: private and reserved ranges, the
          server's own addresses, allowed addresses and verified search engine crawlers. Each key
          also has a limit of bans an hour. A refusal says which; do not try to work around it.
        MARKDOWN;

    /**
     * The tools, from McpTool: the list the panel shows too.
     */
    protected function boot(): void
    {
        $this->tools = array_map(static fn (McpTool $tool): string => $tool->tool(), McpTool::cases());
    }
}
