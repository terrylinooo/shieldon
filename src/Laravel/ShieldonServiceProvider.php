<?php

declare(strict_types=1);

namespace Shieldon\Laravel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use UnexpectedValueException;

final class ShieldonServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/shieldon.php', 'shieldon');

        $this->app->singleton(InspectionPipeline::class, function (Application $app): InspectionPipeline {
            /** @var list<class-string> $classes */
            $classes = $app->make(Config::class)->get('shieldon.stages', []);

            $stages = array_map(static function (string $class) use ($app): Stage {
                $stage = $app->make($class);

                if (! $stage instanceof Stage) {
                    throw new UnexpectedValueException(sprintf(
                        'shieldon.stages: %s must implement %s.', $class, Stage::class,
                    ));
                }

                return $stage;
            }, $classes);

            return new InspectionPipeline($stages);
        });

        $this->app->singleton(Firewall::class, fn (Application $app): Firewall => new Firewall(
            $app->make(InspectionPipeline::class),
            $app->make(LaravelEventDispatcher::class),
        ));
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('shieldon', FirewallMiddleware::class);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/shieldon.php' => config_path('shieldon.php'),
            ], 'shieldon-config');
        }
    }
}
