<?php

declare(strict_types=1);

namespace Shieldon\Laravel;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Dns\CachedResolver;
use Shieldon\Core\Dns\SystemResolver;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Filters\RefererFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Support\CarbonClock;
use Shieldon\Laravel\Support\Options;
use UnexpectedValueException;

final class ShieldonServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/shieldon.php', 'shieldon');

        $this->registerInfrastructure();
        $this->registerStages();

        $this->app->singleton(InspectionPipeline::class, function (Application $app): InspectionPipeline {
            $classes = $app->make(Config::class)->get('shieldon.stages', []);

            if (! is_array($classes)) {
                throw new UnexpectedValueException('shieldon.stages must be a list of class names.');
            }

            $stages = array_map(static function (mixed $class) use ($app): Stage {
                $stage = is_string($class) ? $app->make($class) : null;

                if (! $stage instanceof Stage) {
                    throw new UnexpectedValueException(sprintf(
                        'shieldon.stages: %s must implement %s.', get_debug_type($stage ?? $class), Stage::class,
                    ));
                }

                return $stage;
            }, array_values($classes));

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

        // <x-shieldon::cookie-script />
        $this->callAfterResolving(BladeCompiler::class, static function (BladeCompiler $blade): void {
            $blade->componentNamespace('Shieldon\\Laravel\\View\\Components', 'shieldon');
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/shieldon.php' => config_path('shieldon.php'),
            ], 'shieldon-config');
        }
    }

    /**
     * Bindings the stages depend on. Each is "if not bound yet", so an app
     * can bind its own implementation first.
     */
    private function registerInfrastructure(): void
    {
        $this->app->singletonIf(Clock::class, CarbonClock::class);

        // Shared-store implementations (cache, database) arrive with the
        // storage layer; until then counters live in the worker process,
        // which under PHP-FPM means one request: the filters only count
        // under Octane or another long-running worker. config/shieldon.php
        // says so too. Bind a shared CounterStore to count across requests.
        $this->app->singletonIf(CounterStore::class, fn (Application $app): CounterStore => new InMemoryCounterStore(
            $app->make(Clock::class),
        ));

        $this->app->singletonIf(HostnameResolver::class, function (Application $app): HostnameResolver {
            $options = Options::from($app->make(Config::class), 'dns');
            $store = $options->all()['cache_store'] ?? null;

            if ($store !== null && ! is_string($store)) {
                throw new InvalidArgumentException('shieldon.dns.cache_store must be a store name or null.');
            }

            return new CachedResolver(
                new SystemResolver,
                $app->make(CacheFactory::class)->store($store),
                ttl: $options->int('cache_ttl', 3600),
                negativeTtl: $options->int('negative_cache_ttl', 300),
            );
        });
    }

    /**
     * Built-in stages are built from config/shieldon.php.
     */
    private function registerStages(): void
    {
        $factory = static fn (Application $app): StageFactory => $app->make(StageFactory::class);

        $this->app->bindIf(IpRule::class, fn (Application $app): IpRule => $factory($app)->ipRule());
        $this->app->bindIf(UserAgentRule::class, fn (Application $app): UserAgentRule => $factory($app)->userAgentRule());
        $this->app->bindIf(HeaderRule::class, fn (Application $app): HeaderRule => $factory($app)->headerRule());
        $this->app->bindIf(RdnsRule::class, fn (Application $app): RdnsRule => $factory($app)->rdnsRule(
            $app->make(HostnameResolver::class),
        ));
        $this->app->bindIf(TrustedBotRule::class, fn (Application $app): TrustedBotRule => $factory($app)->trustedBotRule(
            $app->make(HostnameResolver::class), $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->bindIf(FrequencyFilter::class, fn (Application $app): FrequencyFilter => $factory($app)->frequencyFilter(
            $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->bindIf(CookieFilter::class, fn (Application $app): CookieFilter => $factory($app)->cookieFilter(
            $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->bindIf(RefererFilter::class, fn (Application $app): RefererFilter => $factory($app)->refererFilter(
            $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->bindIf(MultiSessionFilter::class, fn (Application $app): MultiSessionFilter => $factory($app)->multiSessionFilter(
            $app->make(CounterStore::class),
        ));
        $this->app->bindIf(SessionLimitFilter::class, fn (Application $app): SessionLimitFilter => $factory($app)->sessionLimitFilter(
            $app->make(CounterStore::class),
        ));
    }
}
