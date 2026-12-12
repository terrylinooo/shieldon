<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Http\Request;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Mcp\ShieldonTool;

final class UnbanIp extends ShieldonTool
{
    protected string $name = McpTool::UnbanIp->value;

    public function __construct(private readonly AgentRequests $requests) {}

    protected function answer(array $arguments, Request $request): array
    {
        return $this->requests->submit(AgentWrite::UnbanIp, $arguments, $request);
    }
}
