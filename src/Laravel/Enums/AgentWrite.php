<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * A change an API key may ask for through the MCP server: the write
 * tools, each run now or, for a key whose writes need approval, held
 * until a person approves it. The value is the tool's name.
 */
enum AgentWrite: string
{
    case BanIp = 'ban_ip';
    case UnbanIp = 'unban_ip';
    case SyncEdge = 'sync_edge';

    /**
     * The permission the key, and the person who approves it, must hold.
     */
    public function permission(): string
    {
        return match ($this) {
            self::BanIp => 'rules:create',
            self::UnbanIp => 'rules:delete',
            self::SyncEdge => 'edge:sync',
        };
    }
}
