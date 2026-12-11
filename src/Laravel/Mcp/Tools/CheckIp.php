<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Agents\IpReport;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class CheckIp extends ShieldonTool
{
    protected string $name = 'check_ip';

    protected string $title = 'Check an IP address';

    protected string $description = 'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.';

    public function __construct(private readonly IpReport $report) {}

    public function permissions(): array
    {
        return ['rules:view'];
    }

    public function schema(JsonSchema $schema): array
    {
        return ['ip' => $schema->string()->description('The IPv4 or IPv6 address.')->required()];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return $this->report->check(self::ip($arguments));
    }
}
