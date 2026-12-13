<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Shieldon\Laravel\ShieldonServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    private static ?string $parallelBasePath = null;

    /**
     * Give each ParaTest worker its own copy of Testbench's skeleton so
     * tests that write into config/, bootstrap/cache/, public/ or storage/
     * never race with another process.
     */
    public static function applicationBasePath(): string
    {
        $token = $_SERVER['TEST_TOKEN'] ?? $_ENV['TEST_TOKEN'] ?? getenv('TEST_TOKEN');

        if (! is_string($token) || $token === '') {
            return parent::applicationBasePath();
        }

        if (self::$parallelBasePath !== null && is_dir(self::$parallelBasePath)) {
            return self::$parallelBasePath;
        }

        $source = parent::applicationBasePath();
        $target = sys_get_temp_dir().'/shieldon-testbench-'.$token.'-'.getmypid();
        $files = new Filesystem;
        $files->deleteDirectory($target);
        $files->ensureDirectoryExists($target);

        foreach (scandir($source) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $from = $source.'/'.$entry;
            $to = $target.'/'.$entry;

            if (is_link($from)) {
                symlink((string) readlink($from), $to);
            } elseif (is_dir($from)) {
                $files->copyDirectory($from, $to);
            } else {
                copy($from, $to);
            }
        }

        self::$parallelBasePath = $target;

        register_shutdown_function(static function () use ($target): void {
            if (is_link($target.'/vendor')) {
                @unlink($target.'/vendor');
            }
            (new Filesystem)->deleteDirectory($target);
        });

        return $target;
    }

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
