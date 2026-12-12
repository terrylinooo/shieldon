<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Shieldon\Laravel\ShieldonServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        // laravel/mcp's own provider, as package discovery loads it in an
        // app: the MCP server at {panel.path}/mcp needs it.
        return [ShieldonServiceProvider::class, McpServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        // The provider's own: what an app gets from "php artisan migrate".
        $this->artisan('migrate')->run();
    }
}
