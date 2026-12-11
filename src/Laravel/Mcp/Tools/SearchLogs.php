<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Laravel\Http\Panel\LogController;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class SearchLogs extends ShieldonTool
{
    protected string $name = 'search_logs';

    protected string $title = 'Search the firewall log';

    protected string $description = 'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.';

    public function __construct(private readonly Container $app) {}

    public function permissions(): array
    {
        return ['logs:view'];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ip' => $schema->string()->description('Only this IP address.'),
            'action' => $schema->string()->enum(array_map(static fn (Action $action): string => $action->value, Action::cases()))->description('Only this action.'),
            'reason' => $schema->string()->enum(array_map(static fn (Reason $reason): string => $reason->value, Reason::cases()))->description('Only this reason.'),
            'since' => $schema->string()->description('From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.'),
            'until' => $schema->string()->description('Before this ISO 8601 time.'),
            'page' => $schema->integer()->min(1)->description('The page, from 1.'),
            'per_page' => $schema->integer()->min(1)->max(LogController::MAX_PER_PAGE)->description('Entries a page, 25 by default.'),
        ];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return self::data(($this->app->make(LogController::class))(self::query($arguments, ['ip', 'action', 'reason', 'since', 'until', 'page', 'per_page'])));
    }
}
