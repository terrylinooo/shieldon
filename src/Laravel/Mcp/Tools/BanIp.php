<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Shieldon\Core\Actions\BanIp as BanAction;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsDestructive]
final class BanIp extends ShieldonTool
{
    protected string $name = 'ban_ip';

    protected string $title = 'Ban an IP address';

    protected string $description = 'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.';

    public function __construct(private readonly AgentRequests $requests) {}

    public function permissions(): array
    {
        return [AgentWrite::BanIp->permission()];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ip' => $schema->string()->description('The IPv4 or IPv6 address.')->required(),
            'seconds' => $schema->integer()->min(1)->max(BanAction::MAX_SECONDS)->description('How long the ban lasts; leave it out for good.'),
            'note' => $schema->string()->max(AgentRequests::MAX_NOTE)->description('Why: shown to the person who approves it.'),
            'dry_run' => $schema->boolean()->description('Only say what would happen.'),
        ];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return $this->requests->submit(AgentWrite::BanIp, $arguments, $request);
    }
}
