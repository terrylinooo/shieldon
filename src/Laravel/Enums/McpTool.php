<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

use Shieldon\Laravel\Mcp\ShieldonTool;
use Shieldon\Laravel\Mcp\Tools;

/**
 * The tools of the MCP server, in the order it lists them: the one list
 * both the server (ShieldonServer) and the panel's "Connect an AI agent"
 * card read, so a tool and its scopes are named once. The value is the
 * tool's name.
 *
 * Naming a class here loads nothing, so the panel can list the tools
 * even when laravel/mcp, which the tool classes extend, is not installed.
 */
enum McpTool: string
{
    case GetDashboard = 'get_dashboard';
    case SearchLogs = 'search_logs';
    case ListRules = 'list_rules';
    case CheckIp = 'check_ip';
    case ExplainIp = 'explain_ip';
    case GetEdgeStatus = 'get_edge_status';
    case BanIp = 'ban_ip';
    case UnbanIp = 'unban_ip';
    case SyncEdge = 'sync_edge';

    /**
     * The scopes a key needs for it.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::GetDashboard => ['dashboard:view'],
            self::SearchLogs => ['logs:view'],
            self::ListRules, self::CheckIp => ['rules:view'],
            self::ExplainIp => ['rules:view', 'logs:view'],
            self::GetEdgeStatus => ['edge:view'],
            self::BanIp => [AgentWrite::BanIp->permission()],
            self::UnbanIp => [AgentWrite::UnbanIp->permission()],
            self::SyncEdge => [AgentWrite::SyncEdge->permission()],
        };
    }

    /**
     * The change it makes, or null for a tool that only reads.
     */
    public function write(): ?AgentWrite
    {
        return AgentWrite::tryFrom($this->value);
    }

    /**
     * @return class-string<ShieldonTool>
     */
    public function tool(): string
    {
        return match ($this) {
            self::GetDashboard => Tools\GetDashboard::class,
            self::SearchLogs => Tools\SearchLogs::class,
            self::ListRules => Tools\ListRules::class,
            self::CheckIp => Tools\CheckIp::class,
            self::ExplainIp => Tools\ExplainIp::class,
            self::GetEdgeStatus => Tools\GetEdgeStatus::class,
            self::BanIp => Tools\BanIp::class,
            self::UnbanIp => Tools\UnbanIp::class,
            self::SyncEdge => Tools\SyncEdge::class,
        };
    }
}
