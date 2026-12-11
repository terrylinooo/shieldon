<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Agents\IpReport;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class ExplainIp extends ShieldonTool
{
    protected string $name = 'explain_ip';

    protected string $title = 'Explain why an IP address is blocked';

    protected string $description = 'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.';

    public function __construct(private readonly IpReport $report) {}

    public function permissions(): array
    {
        return ['rules:view', 'logs:view'];
    }

    public function schema(JsonSchema $schema): array
    {
        return ['ip' => $schema->string()->description('The IPv4 or IPv6 address.')->required()];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return $this->report->explain(self::ip($arguments));
    }
}
