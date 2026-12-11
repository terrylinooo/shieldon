<?php

declare(strict_types=1);

namespace Shieldon\Laravel;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use InvalidArgumentException;
use Shieldon\Core\Actions\AllowIp;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\KeepOffEdge;
use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Actions\RevokeAllow;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Contracts\WebhookPoster;
use Shieldon\Core\Dns\CachedResolver;
use Shieldon\Core\Dns\SystemResolver;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\ExpiredPruned;
use Shieldon\Core\Events\IpAllowed;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\IpUnbanned;
use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Core\Events\VisitorBlocked;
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
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Captcha\HttpFormPoster;
use Shieldon\Laravel\Console\AlertTestCommand;
use Shieldon\Laravel\Console\BanCommand;
use Shieldon\Laravel\Console\DoctorCommand;
use Shieldon\Laravel\Console\EdgeRangesCommand;
use Shieldon\Laravel\Console\EdgeSyncCommand;
use Shieldon\Laravel\Console\InstallCommand;
use Shieldon\Laravel\Console\ListCommand;
use Shieldon\Laravel\Console\MigrateConfigCommand;
use Shieldon\Laravel\Console\PruneCommand;
use Shieldon\Laravel\Console\UnbanCommand;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Edge\HttpEdgeHttp;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Http\Controllers\ChallengeController;
use Shieldon\Laravel\Http\Middleware\AuthorizePanel;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Laravel\Http\Middleware\PanelHeaders;
use Shieldon\Laravel\Http\Panel;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Listeners\QueueLogEntry;
use Shieldon\Laravel\Listeners\RefreshCachedSettings;
use Shieldon\Laravel\Listeners\SendFirewallAlert;
use Shieldon\Laravel\Notifications\HttpWebhookPoster;
use Shieldon\Laravel\Settings\EncrypterSecretBox;
use Shieldon\Laravel\Settings\LazySecretBox;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Storage\DatabaseEdgeStateRepository;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;
use Shieldon\Laravel\Storage\LogoStore;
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

        $this->app->singleton(Firewall::class, function (Application $app): Firewall {
            $seconds = Options::of($app->make(Settings::class), 'bans')->nullableInt('temporary_seconds', 3600);

            return new Firewall(
                $app->make(InspectionPipeline::class),
                $app->make(LaravelEventDispatcher::class),
                $seconds === null ? null : new TemporaryBans($app->make(RuleRepository::class), $app->make(Clock::class), $seconds),
                $app->make(Clock::class),
            );
        });

        $this->registerChallenges();
        $this->registerActions();

        // Core's Slack, Discord and Telegram senders post through Laravel's
        // HTTP client. Bind your own WebhookPoster first to post otherwise.
        $this->app->singletonIf(WebhookPoster::class, fn (Application $app): WebhookPoster => new HttpWebhookPoster(
            $app->make(HttpFactory::class),
            Options::from($app->make(Config::class), 'notifications')->int('timeout', 5),
        ));

        $this->registerEdge();

        $this->app->singleton(Shieldon::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('shieldon', FirewallMiddleware::class);

        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'shieldon');
        $this->loadTranslationsFrom(__DIR__.'/../../resources/lang', 'shieldon');
        $this->registerChallengeRoute($router);
        $this->registerPanel($router, $this->app->make(Gate::class));

        $this->registerListeners($this->app->make(Events::class));

        // <x-shieldon::cookie-script />
        $this->callAfterResolving(BladeCompiler::class, static function (BladeCompiler $blade): void {
            $blade->componentNamespace('Shieldon\\Laravel\\View\\Components', 'shieldon');
        });

        if ($this->app->runningInConsole()) {
            AboutCommand::add('Shieldon', static fn (): array => ['Version' => Firewall::VERSION]);

            $this->publishes([
                __DIR__.'/../../config/shieldon.php' => config_path('shieldon.php'),
            ], 'shieldon-config');

            $this->publishesMigrations([
                __DIR__.'/../../database/migrations' => database_path('migrations'),
            ], 'shieldon-migrations');

            $this->publishes([
                __DIR__.'/../../resources/views' => resource_path('views/vendor/shieldon'),
            ], 'shieldon-views');

            $this->publishes([
                __DIR__.'/../../resources/lang' => lang_path('vendor/shieldon'),
            ], 'shieldon-lang');

            // The admin panel's built assets; shieldon:install publishes them.
            $this->publishes([
                __DIR__.'/../../public' => public_path(Panel\PanelAssets::PUBLIC_PATH),
            ], 'shieldon-assets');

            $this->commands([
                InstallCommand::class,
                DoctorCommand::class,
                BanCommand::class,
                UnbanCommand::class,
                ListCommand::class,
                PruneCommand::class,
                MigrateConfigCommand::class,
                AlertTestCommand::class,
                EdgeSyncCommand::class,
                EdgeRangesCommand::class,
            ]);
        }
    }

    /**
     * Logging, notifications and cache busting listen to Core's events.
     * The first two only queue work; the cache flush must be immediate.
     */
    private function registerListeners(Events $events): void
    {
        $events->listen(VisitorBlocked::class, QueueLogEntry::class);
        $events->listen([IpBanned::class, BanEscalated::class], SendFirewallAlert::class);
        $events->listen(SettingsUpdated::class, RefreshCachedSettings::class);
        $events->listen([IpBanned::class, IpUnbanned::class, IpAllowed::class, BanEscalated::class, ExpiredPruned::class, SettingsUpdated::class], QueueEdgeSync::class);
    }

    /**
     * The edge firewall sync (shieldon.edge) and the edge networks the
     * client IP is read behind (shieldon.trusted_proxies).
     */
    private function registerEdge(): void
    {
        // Core's edge drivers send through Laravel's HTTP client. Bind your
        // own EdgeHttp first to send otherwise.
        $this->app->singletonIf(EdgeHttp::class, fn (Application $app): EdgeHttp => new HttpEdgeHttp(
            $app->make(HttpFactory::class),
            $app->make(EdgeSetup::class)->timeout(),
        ));

        $this->app->singletonIf(EdgeStateRepository::class, function (Application $app): EdgeStateRepository {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new DatabaseEdgeStateRepository(
                $app->make(ConnectionResolverInterface::class),
                $database->connection,
                $database->table('edge_syncs'),
                $database->table('edge_entries'),
            );
        });

        $this->app->singleton(EdgeSetup::class);

        // Credentials stored from the panel are sealed with APP_KEY. Bind
        // your own SecretBox first to seal them otherwise.
        $this->app->singletonIf(SecretBox::class, static fn (Application $app): SecretBox => new EncrypterSecretBox(
            $app->make(StringEncrypter::class),
        ));

        // The refreshed edge ranges live in the database, so every server
        // trusts the same copy; requests read it from the settings cache.
        $this->app->singleton(EdgeRangesStore::class, static function (Application $app): EdgeRangesStore {
            $config = $app->make(Config::class);
            $database = DatabaseOptions::from($config);
            $settings = Options::from($config, 'settings');
            $ttl = $settings->int('cache_ttl', 3600);
            $store = $settings->nullableString('cache_store');

            return new EdgeRangesStore(
                $app->make(ConnectionResolverInterface::class),
                $app->make(Clock::class),
                $ttl < 1 ? null : $app->make(CacheFactory::class)->store($store === '' ? null : $store),
                $ttl,
                $database->connection,
                $database->table('files'),
            );
        });

        $this->app->singleton(VisitorFactory::class, static fn (Application $app): VisitorFactory => VisitorFactory::fromConfig(
            $app->make(Config::class),
            $app->make(EdgeRangesStore::class),
        ));
    }

    /**
     * The state-changing use cases the facade, the Artisan commands and the
     * panel share.
     */
    private function registerActions(): void
    {
        $this->app->singleton(BanIp::class, fn (Application $app): BanIp => new BanIp(
            $app->make(RuleRepository::class), $app->make(Clock::class), $app->make(LaravelEventDispatcher::class),
        ));

        $this->app->singleton(UnbanIp::class, fn (Application $app): UnbanIp => new UnbanIp(
            $app->make(RuleRepository::class), $app->make(LaravelEventDispatcher::class),
        ));

        $this->app->singleton(AllowIp::class, fn (Application $app): AllowIp => new AllowIp(
            $app->make(RuleRepository::class), $app->make(Clock::class), $app->make(LaravelEventDispatcher::class),
        ));

        $this->app->singleton(RevokeAllow::class, fn (Application $app): RevokeAllow => new RevokeAllow(
            $app->make(RuleRepository::class), $app->make(LaravelEventDispatcher::class),
        ));

        $this->app->singleton(ResetCounters::class, fn (Application $app): ResetCounters => new ResetCounters(
            $app->make(InspectionPipeline::class), $app->make(LaravelEventDispatcher::class),
        ));

        $this->app->singleton(KeepOffEdge::class, fn (Application $app): KeepOffEdge => new KeepOffEdge(
            $app->make(UpdateSettings::class),
        ));

        $this->app->singleton(UpdateSettings::class, fn (Application $app): UpdateSettings => new UpdateSettings(
            $app->make(SettingsRepository::class),
            $app->make(SettingsSchema::class),
            $app->make(SettingsLoader::class)->static(),
            $app->make(LaravelEventDispatcher::class),
            // A driver that is not registered or lacks its keys would turn
            // every challenge into an error page: refuse it here instead,
            // and an edge provider switched on that cannot be built.
            static function (Settings $settings, array $changed) use ($app): void {
                if (in_array('captcha.driver', $changed, true)) {
                    $app->make(CaptchaManager::class)->assertUsable(Options::of($settings, 'captcha')->string('driver', 'image'));
                }

                $app->make(EdgeSetup::class)->assertUsable($settings, $changed);
            },
            // Resolved only when a credential is stored, so a site without
            // APP_KEY can still change the other settings.
            new LazySecretBox(static fn (): SecretBox => $app->make(SecretBox::class)),
        ));

        $this->app->singleton(Panel\PanelAssets::class, fn (Application $app): Panel\PanelAssets => new Panel\PanelAssets(
            $app->make(UrlGenerator::class),
            $app->publicPath(Panel\PanelAssets::PUBLIC_PATH),
            __DIR__.'/../../public',
        ));

        $this->app->singleton(Dashboard::class, fn (Application $app): Dashboard => new Dashboard(
            $app->make(RuleRepository::class),
            $app->make(LogRepository::class),
            $app->make(Clock::class),
            Options::from($app->make(Config::class), 'panel')->int('dashboard_days', 7),
        ));

        $this->app->singleton(PruneExpired::class, fn (Application $app): PruneExpired => new PruneExpired(
            $app->make(RuleRepository::class),
            $app->make(LogRepository::class),
            $app->make(Clock::class),
            $app->make(LaravelEventDispatcher::class),
        ));
    }

    /**
     * The CAPTCHA drivers and the action behind the challenge form.
     */
    private function registerChallenges(): void
    {
        $this->app->singleton(CaptchaManager::class);

        $this->app->singletonIf(FormPoster::class, fn (Application $app): FormPoster => new HttpFormPoster(
            $app->make(HttpFactory::class),
            Options::from($app->make(Config::class), 'captcha')->int('timeout', 5),
        ));

        $this->app->singleton(ResolveChallenge::class, fn (Application $app): ResolveChallenge => new ResolveChallenge(
            $app->make(RuleRepository::class),
            $app->make(InspectionPipeline::class),
            $app->make(LaravelEventDispatcher::class),
        ));
    }

    /**
     * POST shieldon.challenge, unless the routes are cached (route:cache
     * already holds it).
     */
    private function registerChallengeRoute(Router $router): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        $route = Options::from($this->app->make(Config::class), 'captcha')->section('route');

        $router->post($route->string('path', 'shieldon/challenge'), ChallengeController::class)
            ->middleware($route->strings('middleware'))
            ->name('shieldon.challenge');
    }

    /**
     * The admin panel: the Blade shell that serves the SPA and its JSON
     * API, under shieldon.panel.path, behind the "viewShieldon" gate.
     *
     * Unless the app defines the gate itself, only the local environment
     * may open the panel, as with Horizon and Telescope.
     */
    private function registerPanel(Router $router, Gate $gate): void
    {
        if (! $gate->has(AuthorizePanel::ABILITY)) {
            $gate->define(AuthorizePanel::ABILITY, fn (mixed $user = null): bool => $this->app->environment('local'));
        }

        $options = Options::from($this->app->make(Config::class), 'panel');
        $domain = $options->nullableString('domain');

        if (! $options->bool('enabled', true) || ($this->app instanceof CachesRoutes && $this->app->routesAreCached())) {
            return;
        }

        $prefix = trim($options->string('path', 'shieldon'), '/');

        // An empty path would put the panel on the app's home page and its
        // API under /api.
        if ($prefix === '') {
            throw new InvalidArgumentException('shieldon.panel.path must not be empty; set shieldon.panel.enabled to false to turn the panel off.');
        }

        $router->group([
            'prefix' => $prefix,
            'domain' => $domain === '' ? null : $domain,
            // PanelHeaders goes first, so even the app middleware's answers,
            // such as the redirect of a guest to the login page, carry it.
            'middleware' => [PanelHeaders::class, ...$options->strings('middleware'), AuthorizePanel::class],
            'as' => 'shieldon.panel.',
        ], static function (Router $router): void {
            $router->prefix('api')->name('api.')->group(static function (Router $router): void {
                $ip = '[0-9A-Fa-f:.]{2,45}';

                $router->get('dashboard', Panel\DashboardController::class)->name('dashboard');
                $router->get('rules', [Panel\RuleController::class, 'index'])->name('rules.index');
                $router->post('rules', [Panel\RuleController::class, 'store'])->name('rules.store');
                $router->get('rules/{ip}', [Panel\RuleController::class, 'show'])->where('ip', $ip)->name('rules.show');
                $router->put('rules/{ip}', [Panel\RuleController::class, 'update'])->where('ip', $ip)->name('rules.update');
                $router->delete('rules/{ip}', [Panel\RuleController::class, 'destroy'])->where('ip', $ip)->name('rules.destroy');
                $router->get('logs', Panel\LogController::class)->name('logs');
                $router->get('edge', [Panel\EdgeController::class, 'show'])->name('edge');
                // Each asks a provider or runs a sync: a few a minute is plenty.
                // Each has its own counter (the prefix), not shared with the
                // other or with the host app's plain throttle:N,1 routes.
                $router->post('edge/test/{provider}', [Panel\EdgeController::class, 'test'])
                    ->whereIn('provider', array_keys(EdgeSetup::DRIVERS))
                    ->middleware(ThrottleRequests::class.':10,1,shieldon-edge-test')
                    ->name('edge.test');
                $router->post('edge/sync', [Panel\EdgeController::class, 'sync'])
                    ->middleware(ThrottleRequests::class.':6,1,shieldon-edge-sync')
                    ->name('edge.sync');
                // What each provider blocks, and the bans changed from there.
                $router->get('edge/blocklist/{provider}', [Panel\EdgeBlocklistController::class, 'show'])
                    ->whereIn('provider', array_keys(EdgeSetup::DRIVERS))
                    ->name('edge.blocklist.show');
                $router->post('edge/blocklist', [Panel\EdgeBlocklistController::class, 'store'])
                    ->middleware(ThrottleRequests::class.':30,1,shieldon-edge-blocklist')
                    ->name('edge.blocklist.store');
                $router->post('edge/blocklist/remove', [Panel\EdgeBlocklistController::class, 'remove'])
                    ->middleware(ThrottleRequests::class.':30,1,shieldon-edge-blocklist')
                    ->name('edge.blocklist.remove');
                // The edge networks' published ranges, as the trusted-proxy presets read them.
                $edges = array_map(static fn (TrustedEdge $edge): string => $edge->value, TrustedEdge::cases());
                $router->get('edge/ranges', [Panel\EdgeRangesController::class, 'index'])->name('edge.ranges.index');
                $router->get('edge/ranges/{edge}', [Panel\EdgeRangesController::class, 'show'])->whereIn('edge', $edges)->name('edge.ranges.show');
                $router->get('edge/ranges/{edge}/check', [Panel\EdgeRangesController::class, 'check'])->whereIn('edge', $edges)->name('edge.ranges.check');
                $router->post('edge/ranges/{edge}', [Panel\EdgeRangesController::class, 'store'])
                    ->whereIn('edge', $edges)
                    ->middleware(ThrottleRequests::class.':30,1,shieldon-edge-ranges')
                    ->name('edge.ranges.store');
                $router->delete('edge/ranges/{edge}', [Panel\EdgeRangesController::class, 'destroy'])
                    ->whereIn('edge', $edges)
                    ->middleware(ThrottleRequests::class.':30,1,shieldon-edge-ranges')
                    ->name('edge.ranges.destroy');
                $router->post('edge/ranges/{edge}/reset', [Panel\EdgeRangesController::class, 'reset'])
                    ->whereIn('edge', $edges)
                    ->middleware(ThrottleRequests::class.':30,1,shieldon-edge-ranges')
                    ->name('edge.ranges.reset');
                // Fetches the provider's list: a few a minute is plenty.
                $router->post('edge/ranges/{edge}/refresh', [Panel\EdgeRangesController::class, 'refresh'])
                    ->whereIn('edge', $edges)
                    ->middleware(ThrottleRequests::class.':6,1,shieldon-edge-refresh')
                    ->name('edge.ranges.refresh');
                $router->get('settings', [Panel\SettingsController::class, 'show'])->name('settings.show');
                $router->put('settings', [Panel\SettingsController::class, 'update'])->name('settings.update');
                $router->post('logo', [Panel\LogoController::class, 'store'])->name('logo.store');
                $router->delete('logo', [Panel\LogoController::class, 'destroy'])->name('logo.destroy');
            });

            // The uploaded logo, outside the API: the SPA shows it in an <img>.
            $router->get('logo', [Panel\LogoController::class, 'show'])->name('logo');

            // The SPA's own pages; React Router takes over in the browser.
            $router->get('{page?}', Panel\ShellController::class)
                ->where('page', 'rules|logs|edge|edge/blocklist/[a-z]+|edge/ranges/[a-z]+|settings')
                ->name('shell');
        });
    }

    /**
     * Bindings the stages depend on. Each is "if not bound yet", so an app
     * can bind its own implementation first.
     */
    private function registerInfrastructure(): void
    {
        $this->app->singletonIf(Clock::class, CarbonClock::class);

        // Counters must outlive the request: under PHP-FPM every request
        // builds a new container, so a process-local store would never trip
        // a filter or a trusted bot lookup budget. Bind your own CounterStore
        // to replace this one.
        $this->app->singletonIf(CounterStore::class, fn (Application $app): CounterStore => new CacheCounterStore(
            $app->make(CacheFactory::class)->store(
                self::cacheStoreName(Options::from($app->make(Config::class), 'counters'), 'counters'),
            ),
            $app->make(Clock::class),
        ));

        // Rules, logs and settings must persist, so they live in the
        // database (run the published migrations). Bind your own
        // implementation of a contract to keep it elsewhere.
        $this->app->singletonIf(RuleRepository::class, function (Application $app): RuleRepository {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new EloquentRuleRepository($app->make(Clock::class), $database->connection, $database->table('rules'));
        });

        $this->app->singletonIf(LogRepository::class, function (Application $app): LogRepository {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new EloquentLogRepository($database->connection, $database->table('logs'));
        });

        $this->app->singletonIf(SettingsRepository::class, function (Application $app): SettingsRepository {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new EloquentSettingsRepository($database->connection, $database->table('settings'));
        });

        $this->app->singletonIf(LogoStore::class, function (Application $app): LogoStore {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new LogoStore($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('files'));
        });

        // config/shieldon.php with the settings stored at run time over it.
        // Bind your own SettingsSchema (SettingsSchema::defaults()->with(...))
        // to add settings.
        $this->app->singletonIf(SettingsSchema::class, static fn (): SettingsSchema => SettingsSchema::defaults());
        $this->app->singleton(Settings::class, static fn (Application $app): Settings => $app->make(SettingsLoader::class)->load());

        $this->app->singletonIf(HostnameResolver::class, function (Application $app): HostnameResolver {
            $options = Options::from($app->make(Config::class), 'dns');

            return new CachedResolver(
                new SystemResolver,
                $app->make(CacheFactory::class)->store(self::cacheStoreName($options, 'dns')),
                ttl: $options->int('cache_ttl', 3600),
                negativeTtl: $options->int('negative_cache_ttl', 300),
            );
        });
    }

    private static function cacheStoreName(Options $options, string $section): ?string
    {
        $store = $options->all()['cache_store'] ?? null;

        if ($store !== null && ! is_string($store)) {
            throw new InvalidArgumentException(sprintf('shieldon.%s.cache_store must be a store name or null.', $section));
        }

        return $store;
    }

    /**
     * Built-in stages are built from config/shieldon.php. Each is built once
     * per container, like the pipeline that holds them.
     */
    private function registerStages(): void
    {
        $factory = static fn (Application $app): StageFactory => $app->make(StageFactory::class);

        $this->app->singletonIf(IpRule::class, fn (Application $app): IpRule => $factory($app)->ipRule());
        $this->app->singletonIf(RuleListRule::class, fn (Application $app): RuleListRule => $factory($app)->ruleListRule(
            $app->make(RuleRepository::class), $app->make(Clock::class),
        ));
        $this->app->singletonIf(UserAgentRule::class, fn (Application $app): UserAgentRule => $factory($app)->userAgentRule());
        $this->app->singletonIf(HeaderRule::class, fn (Application $app): HeaderRule => $factory($app)->headerRule());
        $this->app->singletonIf(RdnsRule::class, fn (Application $app): RdnsRule => $factory($app)->rdnsRule(
            $app->make(HostnameResolver::class),
        ));
        $this->app->singletonIf(TrustedBotRule::class, fn (Application $app): TrustedBotRule => $factory($app)->trustedBotRule(
            $app->make(HostnameResolver::class), $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->singletonIf(FrequencyFilter::class, fn (Application $app): FrequencyFilter => $factory($app)->frequencyFilter(
            $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->singletonIf(CookieFilter::class, fn (Application $app): CookieFilter => $factory($app)->cookieFilter(
            $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->singletonIf(RefererFilter::class, fn (Application $app): RefererFilter => $factory($app)->refererFilter(
            $app->make(CounterStore::class), $app->make(Clock::class),
        ));
        $this->app->singletonIf(MultiSessionFilter::class, fn (Application $app): MultiSessionFilter => $factory($app)->multiSessionFilter(
            $app->make(CounterStore::class),
        ));
        $this->app->singletonIf(SessionLimitFilter::class, fn (Application $app): SessionLimitFilter => $factory($app)->sessionLimitFilter(
            $app->make(CounterStore::class),
        ));
    }
}
