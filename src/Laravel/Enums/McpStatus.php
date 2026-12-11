<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Whether the MCP server at {panel.path}/mcp is there, and if not, why.
 */
enum McpStatus: string
{
    /** On, and laravel/mcp is installed: agents can connect. */
    case Available = 'available';

    /** Turned off with SHIELDON_MCP_ENABLED=false (shieldon.mcp.enabled). */
    case Disabled = 'disabled';

    /** On, but laravel/mcp, which serves it, is not installed. */
    case NotInstalled = 'not_installed';

    /**
     * On and installed, but the routes are cached and the cache has no
     * /mcp (it was made before): php artisan route:cache (or optimize)
     * again.
     */
    case NotRouted = 'not_routed';
}
