<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Laravel\Http\Panel\DashboardController;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class GetDashboard extends ShieldonTool
{
    protected string $name = 'get_dashboard';

    protected string $title = 'Get the dashboard';

    protected string $description = 'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.';

    public function __construct(private readonly Container $app) {}

    public function permissions(): array
    {
        return ['dashboard:view'];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return self::data(($this->app->make(DashboardController::class))());
    }
}
