<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Routing\UrlGenerator;
use Shieldon\Laravel\Enums\McpStatus;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Support\Options;

/**
 * Where the MCP server is and whether it is there: what the service
 * provider reads to register /mcp, and what the API keys screen shows a
 * person connecting an agent. Nothing here is a secret.
 */
final readonly class McpEndpoint
{
    /**
     * @param  bool  $installed  whether laravel/mcp is installed
     * @param  (Closure(): bool)|null  $cachedRoute  null when the routes are not cached; otherwise
     *                                               whether the cached routes hold shieldon.mcp
     */
    public function __construct(
        private Config $config,
        private UrlGenerator $urls,
        private bool $installed,
        private ?Closure $cachedRoute = null,
    ) {}

    /**
     * With cached routes (php artisan route:cache or optimize), the
     * configuration no longer decides whether /mcp is there: the cache
     * does, as it was when it was made. So the route itself is asked, and
     * an endpoint without one is never called available.
     */
    public function status(): McpStatus
    {
        if ($this->cachedRoute !== null && $this->installed && ($this->cachedRoute)()) {
            return McpStatus::Available;
        }

        if (! Options::from($this->config, 'mcp')->bool('enabled', true)) {
            return McpStatus::Disabled;
        }

        if (! $this->installed) {
            return McpStatus::NotInstalled;
        }

        return $this->cachedRoute === null ? McpStatus::Available : McpStatus::NotRouted;
    }

    /**
     * Whether laravel/mcp, which serves the endpoint, is installed.
     */
    public function installed(): bool
    {
        return $this->installed;
    }

    /**
     * The endpoint's absolute URL: the panel's own, on its domain if it
     * has one, with /mcp after it. Given even when the server is not
     * there, as where it will be.
     */
    public function url(): string
    {
        return rtrim($this->urls->route('shieldon.panel.shell'), '/').'/mcp';
    }

    /**
     * For the panel: the status, the URL and each tool with the scopes it
     * needs and whether it writes.
     *
     * @return array{status: string, url: string, tools: list<array{name: string, scopes: list<string>, writes: bool}>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status()->value,
            'url' => $this->url(),
            'tools' => array_map(static fn (McpTool $tool): array => [
                'name' => $tool->value,
                'scopes' => $tool->permissions(),
                'writes' => $tool->write() !== null,
            ], McpTool::cases()),
        ];
    }
}
