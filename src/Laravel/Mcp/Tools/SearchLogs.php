<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Http\Panel\LogController;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class SearchLogs extends ShieldonTool
{
    protected string $name = McpTool::SearchLogs->value;

    public function __construct(private readonly Container $app) {}

    protected function answer(array $arguments, Request $request): array
    {
        return self::data(($this->app->make(LogController::class))(self::query($arguments, ['ip', 'action', 'reason', 'since', 'until', 'page', 'per_page'])));
    }
}
