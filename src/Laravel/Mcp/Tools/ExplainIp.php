<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Agents\IpReport;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class ExplainIp extends ShieldonTool
{
    protected string $name = McpTool::ExplainIp->value;

    public function __construct(private readonly IpReport $report) {}

    protected function answer(array $arguments, Request $request): array
    {
        return $this->report->explain(self::ip($arguments));
    }
}
