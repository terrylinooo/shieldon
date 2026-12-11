<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsIdempotent]
final class SyncEdge extends ShieldonTool
{
    protected string $name = 'sync_edge';

    protected string $title = 'Sync the edge firewalls';

    protected string $description = 'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.';

    public function __construct(private readonly AgentRequests $requests) {}

    public function permissions(): array
    {
        return [AgentWrite::SyncEdge->permission()];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'note' => $schema->string()->max(AgentRequests::MAX_NOTE)->description('Why: shown to the person who approves it.'),
            'dry_run' => $schema->boolean()->description('Only say what would happen.'),
        ];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return $this->requests->submit(AgentWrite::SyncEdge, $arguments, $request);
    }
}
