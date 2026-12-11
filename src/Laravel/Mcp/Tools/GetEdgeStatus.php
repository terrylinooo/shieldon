<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Http\Panel\EdgeController;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class GetEdgeStatus extends ShieldonTool
{
    protected string $name = 'get_edge_status';

    protected string $title = 'Get the edge firewalls\' status';

    protected string $description = 'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.';

    public function __construct(private readonly Container $app) {}

    public function permissions(): array
    {
        return ['edge:view'];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return self::data($this->app->make(EdgeController::class)->show());
    }
}
