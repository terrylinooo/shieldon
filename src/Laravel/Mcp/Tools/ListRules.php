<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Http\Panel\RuleController;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class ListRules extends ShieldonTool
{
    protected string $name = McpTool::ListRules->value;

    public function __construct(private readonly Container $app) {}

    protected function answer(array $arguments, Request $request): array
    {
        return self::data($this->app->make(RuleController::class)->index(self::query($arguments, ['ip', 'type', 'page', 'per_page'])));
    }
}
