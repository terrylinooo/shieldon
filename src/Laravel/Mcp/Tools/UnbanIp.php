<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Mcp\ShieldonTool;

final class UnbanIp extends ShieldonTool
{
    protected string $name = 'unban_ip';

    protected string $title = 'Lift the ban of an IP address';

    protected string $description = 'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.';

    public function __construct(private readonly AgentRequests $requests) {}

    public function permissions(): array
    {
        return [AgentWrite::UnbanIp->permission()];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ip' => $schema->string()->description('The IPv4 or IPv6 address.')->required(),
            'reset_counters' => $schema->boolean()->description('Start the filters\' counts for it over (the default), so it is not challenged again at once.'),
            'note' => $schema->string()->max(AgentRequests::MAX_NOTE)->description('Why: shown to the person who approves it.'),
            'dry_run' => $schema->boolean()->description('Only say what would happen.'),
        ];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return $this->requests->submit(AgentWrite::UnbanIp, $arguments, $request);
    }
}
