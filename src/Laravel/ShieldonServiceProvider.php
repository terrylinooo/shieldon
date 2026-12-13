<?php

declare(strict_types=1);

namespace Shieldon\Laravel;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Foundation\Http\Kernel as FoundationHttpKernel;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use Laravel\Mcp\Server\Registrar as McpRegistrar;
use Shieldon\Core\Actions\AllowIp;
use Shieldon\Core\Actions\ArrangePipeline;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\KeepOffEdge;
use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Actions\RevokeAllow;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Components\ComponentStage;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\ComponentRepository;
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
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Filters\RefererFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Rules\RequestedBans;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Settings\Setting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Agents\McpCatalog;
use Shieldon\Laravel\Agents\McpEndpoint;
use Shieldon\Laravel\Auth\ClosedGate;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Captcha\HttpFormPoster;
use Shieldon\Laravel\Console\AdminCommand;
use Shieldon\Laravel\Console\AlertTestCommand;
use Shieldon\Laravel\Console\BanCommand;
use Shieldon\Laravel\Console\DoctorCommand;
use Shieldon\Laravel\Console\EdgeRangesCommand;
use Shieldon\Laravel\Console\EdgeSyncCommand;
use Shieldon\Laravel\Console\HoneypotCommand;
use Shieldon\Laravel\Console\InstallCommand;
use Shieldon\Laravel\Console\ListCommand;
use Shieldon\Laravel\Console\MigrateConfigCommand;
use Shieldon\Laravel\Console\PipelineCommand;
use Shieldon\Laravel\Console\PruneCommand;
use Shieldon\Laravel\Console\UnbanCommand;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Edge\HttpEdgeHttp;
use Shieldon\Laravel\Enums\McpStatus;
use Shieldon\Laravel\Events\ApprovalRequested;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Honeypot\TrapRoutes;
use Shieldon\Laravel\Http\Api;
use Shieldon\Laravel\Http\Controllers\ChallengeController;
use Shieldon\Laravel\Http\Middleware\ApiResponses;
use Shieldon\Laravel\Http\Middleware\AuthenticateApiKey;
use Shieldon\Laravel\Http\Middleware\AuthorizePanel;
use Shieldon\Laravel\Http\Middleware\CatchProbes;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Laravel\Http\Middleware\PanelHeaders;
use Shieldon\Laravel\Http\Middleware\RequireAccounts;
use Shieldon\Laravel\Http\Middleware\RequireConfirmation;
use Shieldon\Laravel\Http\Middleware\RequirePermission;
use Shieldon\Laravel\Http\Panel;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Inspection\PipelineCatalog;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Listeners\QueueLogEntry;
use Shieldon\Laravel\Listeners\RefreshCachedSettings;
use Shieldon\Laravel\Listeners\SendApprovalAlert;
use Shieldon\Laravel\Listeners\SendFirewallAlert;
use Shieldon\Laravel\Mcp\ShieldonServer;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Notifications\HttpWebhookPoster;
use Shieldon\Laravel\Probes\ProbeSettings;
use Shieldon\Laravel\Probes\RouterPaths;
use Shieldon\Laravel\Settings\EncrypterSecretBox;
use Shieldon\Laravel\Settings\LazySecretBox;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Storage\AccountStore;
use Shieldon\Laravel\Storage\ApiKeyStore;
use Shieldon\Laravel\Storage\ApprovalStore;
use Shieldon\Laravel\Storage\AuditStore;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Storage\ComponentStore;
use Shieldon\Laravel\Storage\DatabaseEdgeStateRepository;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Laravel\Support\CarbonClock;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;
use Shieldon\Laravel\System\ConfigVariables;
use UnexpectedValueException;

final class ShieldonServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/shieldon.php', 'shieldon');

        $this->registerInfrastructure();
        $this->registerStages();

        // The stages in force: shieldon.stages, Shieldon's own stages and
        // the components built in the panel, in the order and with the
        // switches stored from the Rule components page (PipelineCatalog).
        $this->app->singleton(PipelineCatalog::class, static fn (Application $app): PipelineCatalog => new PipelineCatalog(
            $app->make(Config::class),
            static fn (): ComponentRepository => $app->make(ComponentRepository::class),
        ));
        // The layout of this request: what the firewall runs (components
        // are read only when one is switched on).
        $this->app->singleton(PipelineLayout::class, static fn (Application $app): PipelineLayout => $app->make(PipelineCatalog::class)->running(
            $app->make(Settings::class),
        ));

        $this->app->singleton(InspectionPipeline::class, static function (Application $app): InspectionPipeline {
            $stages = array_map(static function (PipelineEntry $entry) use ($app): Stage {
                if ($entry->component !== null) {
                    return new ComponentStage($entry->component);
                }

                $stage = $app->make((string) $entry->class);

                if (! $stage instanceof Stage) {
                    throw new UnexpectedValueException(sprintf(
                        'shieldon.stages: %s must implement %s.', get_debug_type($stage), Stage::class,
                    ));
                }

                return $stage;
            }, $app->make(PipelineLayout::class)->enabled());

            return new InspectionPipeline($stages);
        });

        $this->app->singleton(Firewall::class, function (Application $app): Firewall {
            $seconds = Options::of($app->make(Settings::class), 'bans')->nullableInt('temporary_seconds', 3600);

            return new Firewall(
                $app->make(InspectionPipeline::class),
                $app->make(LaravelEventDispatcher::class),
                $seconds === null ? null : new TemporaryBans($app->make(RuleRepository::class), $app->make(Clock::class), $seconds),
                $app->make(Clock::class),
                new RequestedBans(
                    $app->make(RuleRepository::class),
                    $app->make(Clock::class),
                    $app->make(CounterStore::class),
                    Options::of($app->make(Settings::class))->int('ipv6_prefix', 64),
                ),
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
        $this->callAfterResolving('migrator', function (Migrator $migrator): void {
            foreach ($this->migrations() as $path) {
                $migrator->path($path);
            }
        });
        $this->registerChallengeRoute($router);
        $this->registerHoneypotRoutes();
        $this->catchUnroutedProbes();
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

            // Only to change them: "php artisan migrate" runs the package's own.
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
                AdminCommand::class,
                DoctorCommand::class,
                BanCommand::class,
                UnbanCommand::class,
                ListCommand::class,
                PruneCommand::class,
                MigrateConfigCommand::class,
                AlertTestCommand::class,
                EdgeSyncCommand::class,
                EdgeRangesCommand::class,
                PipelineCommand::class,
                HoneypotCommand::class,
            ]);
        }
    }

    /**
     * The package's migrations "php artisan migrate" runs, from where
     * Composer put them, so upgrading Shieldon needs no publishing: none
     * when shieldon.database.migrations is false, and none the app has a
     * copy of in database/migrations (published by vendor:publish
     * --tag=shieldon-migrations, under a newer timestamp), which runs instead.
     *
     * @return list<string>
     */
    private function migrations(): array
    {
        if ($this->app->make(Config::class)->get('shieldon.database.migrations', true) === false) {
            return [];
        }

        $name = static fn (string $file): string => (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($file, '.php'));
        $published = array_map($name, glob(database_path('migrations/*.php')) ?: []);

        return array_values(array_filter(
            glob(__DIR__.'/../../database/migrations/*.php') ?: [],
            static fn (string $file): bool => ! in_array($name($file), $published, true),
        ));
    }

    /**
     * Logging, notifications and cache busting listen to Core's events.
     * The first two only queue work; the cache flush must be immediate.
     */
    private function registerListeners(Events $events): void
    {
        $events->listen(VisitorBlocked::class, QueueLogEntry::class);
        $events->listen([IpBanned::class, BanEscalated::class], SendFirewallAlert::class);
        $events->listen(ApprovalRequested::class, SendApprovalAlert::class);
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
                ProbeSettings::assertUsable($settings, $changed);
            },
            // Resolved only when a credential is stored, so a site without
            // APP_KEY can still change the other settings.
            new LazySecretBox(static fn (): SecretBox => $app->make(SecretBox::class)),
        ));

        $this->app->singleton(ArrangePipeline::class, fn (Application $app): ArrangePipeline => new ArrangePipeline(
            $app->make(UpdateSettings::class),
        ));

        $this->app->singleton(Panel\PanelAssets::class, fn (Application $app): Panel\PanelAssets => new Panel\PanelAssets(
            $app->make(UrlGenerator::class),
            $app->publicPath(Panel\PanelAssets::PUBLIC_PATH),
            __DIR__.'/../../public',
        ));

        // Not a singleton: the config and the request are read each time.
        $this->app->bind(McpEndpoint::class, fn (Application $app): McpEndpoint => new McpEndpoint(
            $app->make(Config::class),
            $app->make(UrlGenerator::class),
            class_exists(McpRegistrar::class),
            $app instanceof CachesRoutes && $app->routesAreCached()
                ? static fn (): bool => $app->make(Router::class)->has('shieldon.mcp')
                : null,
        ));

        // The API docs list the MCP tools with their input schemas, built
        // with Illuminate's JSON Schema builder, missing before Laravel 12.41.
        $this->app->bind(McpCatalog::class, static fn (Application $app): McpCatalog => new McpCatalog(
            $app->make(McpEndpoint::class),
            class_exists(JsonSchema::class),
        ));

        // The System page reads the app's published config/shieldon.php, the package's without one.
        $this->app->singleton(ConfigVariables::class, fn (Application $app): ConfigVariables => new ConfigVariables([
            $app->configPath('shieldon.php'),
            ConfigVariables::PACKAGE_FILE,
        ]));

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
     * A route for each decoy URL of the trap file (TrapRoutes), so a
     * trap reaches the firewall wherever its middleware runs. Read from
     * the file at boot unless the routes are cached; a missing or broken
     * file registers none (the doctor says why).
     */
    private function registerHoneypotRoutes(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        try {
            $traps = $this->app->make(TrapFile::class)->load();
        } catch (InvalidConfig) {
            // A request must not fail for it: the doctor reports the setting.
            return;
        }

        if ($traps !== null) {
            $this->app->make(TrapRoutes::class)->register($traps);
        }
    }

    /**
     * The admin panel: the Blade shell that serves the SPA and its JSON
     * API, under shieldon.panel.path. Everything but the login page and
     * the sign-in endpoints needs someone signed in (AuthorizePanel), and
     * every API endpoint its permission (RequirePermission); sensitive
     * changes need a recent confirmation (RequireConfirmation).
     *
     * No environment opens the panel without signing in. In gate mode the
     * "viewShieldon" gate must be defined by the app; until then it
     * refuses everyone.
     */
    private function registerPanel(Router $router, Gate $gate): void
    {
        if (! $gate->has(AuthorizePanel::ABILITY)) {
            $gate->define(AuthorizePanel::ABILITY, ClosedGate::callback());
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
            throw new InvalidConfig('shieldon.panel.path must not be empty; set shieldon.panel.enabled to false to turn the panel off.');
        }

        $can = static fn (string $permission): string => RequirePermission::class.':'.$permission;
        $sudo = RequireConfirmation::class;
        $accounts = RequireAccounts::class;

        $router->group([
            'prefix' => $prefix,
            'domain' => $domain === '' ? null : $domain,
            // PanelHeaders goes first, so even the app middleware's answers,
            // such as the redirect of a guest to the login page, carry it.
            'middleware' => [PanelHeaders::class, ...$options->strings('middleware')],
            'as' => 'shieldon.panel.',
        ], static function (Router $router) use ($can, $sudo, $accounts): void {
            // Open to guests: the login page and signing in and out.
            $router->get('login', Panel\ShellController::class)->middleware($accounts)->name('login');
            $router->prefix('api/auth')->name('api.auth.')->group(static function (Router $router) use ($accounts): void {
                $router->get('session', [Panel\AuthController::class, 'session'])->name('session');
                $router->post('login', [Panel\AuthController::class, 'login'])->middleware($accounts)->name('login');
                $router->post('two-factor', [Panel\AuthController::class, 'twoFactor'])->middleware($accounts)->name('two-factor');
                $router->post('logout', [Panel\AuthController::class, 'logout'])->middleware($accounts)->name('logout');
            });

            // Signed in, even before a required second factor is set up.
            $router->middleware([AuthorizePanel::class.':'.AuthorizePanel::SETUP, $accounts])->group(static function (Router $router) use ($sudo): void {
                $router->post('api/auth/confirm', [Panel\AuthController::class, 'confirm'])
                    ->middleware(ThrottleRequests::class.':20,1,shieldon-confirm')
                    ->name('api.auth.confirm');
                $router->get('api/account', [Panel\AccountController::class, 'show'])->name('api.account.show');
                $router->post('api/account/two-factor', [Panel\AccountController::class, 'begin'])->middleware($sudo)->name('api.account.two-factor.begin');
                $router->post('api/account/two-factor/confirm', [Panel\AccountController::class, 'confirm'])->name('api.account.two-factor.confirm');
            });

            $router->middleware(AuthorizePanel::class)->group(static function (Router $router) use ($can, $sudo, $accounts): void {
                $router->prefix('api')->name('api.')->group(static function (Router $router) use ($can, $sudo, $accounts): void {
                    $ip = '[0-9A-Fa-f:.]{2,45}';

                    $router->get('dashboard', Panel\DashboardController::class)->middleware($can('dashboard:view'))->name('dashboard');
                    $router->get('rules', [Panel\RuleController::class, 'index'])->middleware($can('rules:view'))->name('rules.index');
                    $router->post('rules', [Panel\RuleController::class, 'store'])->middleware($can('rules:create'))->name('rules.store');
                    $router->get('rules/{ip}', [Panel\RuleController::class, 'show'])->where('ip', $ip)->middleware($can('rules:view'))->name('rules.show');
                    $router->put('rules/{ip}', [Panel\RuleController::class, 'update'])->where('ip', $ip)->middleware($can('rules:update'))->name('rules.update');
                    $router->delete('rules/{ip}', [Panel\RuleController::class, 'destroy'])->where('ip', $ip)->middleware($can('rules:delete'))->name('rules.destroy');
                    $router->get('logs', Panel\LogController::class)->middleware($can('logs:view'))->name('logs');
                    $router->get('audit', Panel\AuditController::class)->middleware($can('audit:view'))->name('audit');
                    $router->get('edge', [Panel\EdgeController::class, 'show'])->middleware($can('edge:view'))->name('edge');
                    // Each asks a provider or runs a sync: a few a minute is plenty.
                    // Each has its own counter (the prefix), not shared with the
                    // other or with the host app's plain throttle:N,1 routes.
                    $router->post('edge/test/{provider}', [Panel\EdgeController::class, 'test'])
                        ->whereIn('provider', array_keys(EdgeSetup::DRIVERS))
                        ->middleware([$can('edge:test'), ThrottleRequests::class.':10,1,shieldon-edge-test'])
                        ->name('edge.test');
                    $router->post('edge/sync', [Panel\EdgeController::class, 'sync'])
                        ->middleware([$can('edge:sync'), ThrottleRequests::class.':6,1,shieldon-edge-sync'])
                        ->name('edge.sync');
                    // What each provider blocks, and the bans changed from there.
                    $router->get('edge/blocklist/{provider}', [Panel\EdgeBlocklistController::class, 'show'])
                        ->whereIn('provider', array_keys(EdgeSetup::DRIVERS))
                        ->middleware($can('edge:view'))
                        ->name('edge.blocklist.show');
                    $router->post('edge/blocklist', [Panel\EdgeBlocklistController::class, 'store'])
                        ->middleware([$can('edge:create'), ThrottleRequests::class.':30,1,shieldon-edge-blocklist'])
                        ->name('edge.blocklist.store');
                    $router->post('edge/blocklist/remove', [Panel\EdgeBlocklistController::class, 'remove'])
                        ->middleware([$can('edge:delete'), ThrottleRequests::class.':30,1,shieldon-edge-blocklist'])
                        ->name('edge.blocklist.remove');
                    // The edge networks' published ranges, as the trusted-proxy presets read them.
                    $edges = array_map(static fn (TrustedEdge $edge): string => $edge->value, TrustedEdge::cases());
                    $router->get('edge/ranges', [Panel\EdgeRangesController::class, 'index'])->middleware($can('edge:view'))->name('edge.ranges.index');
                    $router->get('edge/ranges/{edge}', [Panel\EdgeRangesController::class, 'show'])->whereIn('edge', $edges)->middleware($can('edge:view'))->name('edge.ranges.show');
                    $router->get('edge/ranges/{edge}/check', [Panel\EdgeRangesController::class, 'check'])->whereIn('edge', $edges)->middleware($can('edge:view'))->name('edge.ranges.check');
                    $router->post('edge/ranges/{edge}', [Panel\EdgeRangesController::class, 'store'])
                        ->whereIn('edge', $edges)
                        ->middleware([$can('edge:create'), ThrottleRequests::class.':30,1,shieldon-edge-ranges'])
                        ->name('edge.ranges.store');
                    $router->delete('edge/ranges/{edge}', [Panel\EdgeRangesController::class, 'destroy'])
                        ->whereIn('edge', $edges)
                        ->middleware([$can('edge:delete'), ThrottleRequests::class.':30,1,shieldon-edge-ranges'])
                        ->name('edge.ranges.destroy');
                    $router->post('edge/ranges/{edge}/reset', [Panel\EdgeRangesController::class, 'reset'])
                        ->whereIn('edge', $edges)
                        ->middleware([$can('edge:update'), ThrottleRequests::class.':30,1,shieldon-edge-ranges'])
                        ->name('edge.ranges.reset');
                    // Fetches the provider's list: a few a minute is plenty.
                    $router->post('edge/ranges/{edge}/refresh', [Panel\EdgeRangesController::class, 'refresh'])
                        ->whereIn('edge', $edges)
                        ->middleware([$can('edge:update'), ThrottleRequests::class.':6,1,shieldon-edge-refresh'])
                        ->name('edge.ranges.refresh');
                    // The inspection pipeline and the components built in the panel.
                    $router->prefix('components')->name('components.')->group(static function (Router $router) use ($can): void {
                        $router->get('/', [Panel\ComponentController::class, 'index'])->middleware($can('components:view'))->name('index');
                        $router->put('pipeline', [Panel\ComponentController::class, 'arrange'])->middleware($can('components:update'))->name('arrange');
                        $router->delete('pipeline', [Panel\ComponentController::class, 'reset'])->middleware($can('components:update'))->name('reset');
                        $router->post('pipeline/check', [Panel\ComponentController::class, 'check'])
                            ->middleware([$can('components:view'), ThrottleRequests::class.':120,1,shieldon-components-check'])
                            ->name('check');
                        // A dry run of a sample request: cheap, but a few a second is plenty.
                        $router->post('trial', [Panel\ComponentController::class, 'trial'])
                            ->middleware([$can('components:view'), ThrottleRequests::class.':60,1,shieldon-components-trial'])
                            ->name('trial');
                        // The scanner probes' catalogue, and a path tried against it.
                        $router->get('probes', [Panel\ProbeController::class, 'index'])->middleware($can('components:view'))->name('probes');
                        $router->post('probes/test', [Panel\ProbeController::class, 'test'])
                            ->middleware([$can('components:view'), ThrottleRequests::class.':60,1,shieldon-components-probes'])
                            ->name('probes.test');
                        $router->post('/', [Panel\ComponentController::class, 'store'])->middleware($can('components:create'))->name('store');
                        $router->put('{id}', [Panel\ComponentController::class, 'update'])->where('id', '[0-9]+')->middleware($can('components:update'))->name('update');
                        $router->delete('{id}', [Panel\ComponentController::class, 'destroy'])->where('id', '[0-9]+')->middleware($can('components:delete'))->name('destroy');
                    });
                    // The edge credentials are checked inside: edge_credentials:update and sudo.
                    $router->get('settings', [Panel\SettingsController::class, 'show'])->middleware($can('settings:view'))->name('settings.show');
                    // How the install is set up and the doctor's checks; the network
                    // checks ask each edge firewall for its list, so a few a minute.
                    $router->get('system', [Panel\SystemController::class, 'show'])->middleware($can('system:view'))->name('system');
                    $router->post('system/network-checks', [Panel\SystemController::class, 'network'])
                        ->middleware([$can('system:view'), $can('edge:test'), ThrottleRequests::class.':3,1,shieldon-system-network'])
                        ->name('system.network');
                    $router->put('settings', [Panel\SettingsController::class, 'update'])->middleware($can('settings:update'))->name('settings.update');
                    $router->post('logo', [Panel\LogoController::class, 'store'])->middleware($can('settings:update'))->name('logo.store');
                    $router->delete('logo', [Panel\LogoController::class, 'destroy'])->middleware($can('settings:update'))->name('logo.destroy');

                    // The signed-in account's own password and second factor.
                    $router->middleware($accounts)->group(static function (Router $router) use ($sudo): void {
                        $router->put('account/password', [Panel\AccountController::class, 'password'])
                            ->middleware(ThrottleRequests::class.':10,1,shieldon-account')
                            ->name('account.password');
                        $router->post('account/two-factor/recovery-codes', [Panel\AccountController::class, 'recoveryCodes'])->middleware($sudo)->name('account.two-factor.recovery-codes');
                        $router->delete('account/two-factor', [Panel\AccountController::class, 'disable'])->middleware($sudo)->name('account.two-factor.disable');
                    });

                    // The REST API's keys: a new one in sudo mode, revoked at once.
                    $router->middleware($accounts)->prefix('api-keys')->name('api-keys.')->group(static function (Router $router) use ($can, $sudo): void {
                        $router->get('/', [Panel\ApiKeyController::class, 'index'])->middleware($can('api_keys:view'))->name('index');
                        $router->post('/', [Panel\ApiKeyController::class, 'store'])
                            ->middleware([$can('api_keys:create'), $sudo, ThrottleRequests::class.':10,1,shieldon-api-keys'])
                            ->name('store');
                        $router->delete('{id}', [Panel\ApiKeyController::class, 'destroy'])->where('id', '[0-9]+')->middleware($can('api_keys:delete'))->name('destroy');
                    });

                    // The API docs: the REST API's OpenAPI document and the MCP server's tools.
                    $router->middleware([$accounts, $can('api_keys:view')])->prefix('docs')->name('docs.')->group(static function (Router $router): void {
                        $router->get('/', [Panel\ApiDocsController::class, 'show'])->name('show');
                        $router->get('openapi.json', [Panel\ApiDocsController::class, 'openApi'])->name('openapi');
                    });

                    // What AI agents asked to change, waiting for a person's approval.
                    $router->middleware($accounts)->prefix('approvals')->name('approvals.')->group(static function (Router $router) use ($can): void {
                        $router->get('/', [Panel\ApprovalController::class, 'index'])->middleware($can('approvals:view'))->name('index');
                        $router->post('{id}/approve', [Panel\ApprovalController::class, 'approve'])
                            ->where('id', '[0-9]+')
                            ->middleware([$can('approvals:update'), ThrottleRequests::class.':60,1,shieldon-approvals'])
                            ->name('approve');
                        $router->post('{id}/reject', [Panel\ApprovalController::class, 'reject'])
                            ->where('id', '[0-9]+')
                            ->middleware([$can('approvals:update'), ThrottleRequests::class.':60,1,shieldon-approvals'])
                            ->name('reject');
                    });

                    // The accounts: Owners only (users:*), every change in sudo mode.
                    $router->middleware($accounts)->prefix('users')->name('users.')->group(static function (Router $router) use ($can, $sudo): void {
                        $id = '[0-9]+';

                        $router->get('/', [Panel\UserController::class, 'index'])->middleware($can('users:view'))->name('index');
                        $router->post('/', [Panel\UserController::class, 'store'])->middleware([$can('users:create'), $sudo])->name('store');
                        $router->put('two-factor-policy', [Panel\UserController::class, 'policy'])->middleware([$can('users:update'), $sudo])->name('policy');
                        $router->put('{id}', [Panel\UserController::class, 'update'])->where('id', $id)->middleware([$can('users:update'), $sudo])->name('update');
                        $router->put('{id}/password', [Panel\UserController::class, 'password'])->where('id', $id)->middleware([$can('users:update'), $sudo])->name('password');
                        $router->delete('{id}/two-factor', [Panel\UserController::class, 'resetTwoFactor'])->where('id', $id)->middleware([$can('users:update'), $sudo])->name('two-factor');
                        $router->delete('{id}', [Panel\UserController::class, 'destroy'])->where('id', $id)->middleware([$can('users:delete'), $sudo])->name('destroy');
                    });
                });

                // The uploaded logo, outside the API: the SPA shows it in an <img>.
                $router->get('logo', [Panel\LogoController::class, 'show'])->name('logo');

                // The SPA's own pages; React Router takes over in the browser.
                $router->get('{page?}', Panel\ShellController::class)
                    ->where('page', 'rules|logs|components|components/about|edge|edge/[a-z]+|edge/blocklist/[a-z]+|edge/ranges/[a-z]+|settings|system|users|api-keys|api-docs|api-docs/mcp|approvals|audit|account')
                    ->name('shell');
            });
        });

        $this->registerApi($router, $prefix, $domain === '' ? null : $domain, $can);
        $this->registerMcp($router, $prefix, $domain === '' ? null : $domain);
    }

    /**
     * The MCP server at {panel.path}/mcp, for AI agents, when laravel/mcp
     * is installed: laravel/mcp's Streamable HTTP transport, stateless
     * like the REST API, behind the same API keys (AuthenticateApiKey).
     * Each tool checks its own permission; see ShieldonServer.
     */
    private function registerMcp(Router $router, string $prefix, ?string $domain): void
    {
        if ($this->app->make(McpEndpoint::class)->status() !== McpStatus::Available) {
            return;
        }

        $options = Options::from($this->app->make(Config::class), 'mcp');

        $router->group([
            'prefix' => $prefix,
            'domain' => $domain,
            'middleware' => [...$options->strings('middleware'), AuthenticateApiKey::class.':'.AuthenticateApiKey::MCP],
        ], function (): void {
            $this->app->make(McpRegistrar::class)->web('mcp', ShieldonServer::class)->name('shieldon.mcp');
        });
    }

    /**
     * The REST API v1 under {panel.path}/api/v1, for scripts and agents:
     * stateless (no "web" group, so no session, cookie or CSRF token), an
     * API key on every request (AuthenticateApiKey), each endpoint its
     * permission (RequirePermission, on the key's scopes), and every
     * answer and error in the API's shape (ApiResponses). The endpoints
     * are the panel's own controllers, so a change made with a key goes
     * through the same Core Action and into the same audit log.
     *
     * @param  Closure(string): string  $can
     */
    private function registerApi(Router $router, string $prefix, ?string $domain, Closure $can): void
    {
        $options = Options::from($this->app->make(Config::class), 'api');

        if (! $options->bool('enabled', true)) {
            return;
        }

        $router->group([
            'prefix' => $prefix.'/api/v1',
            'domain' => $domain,
            'middleware' => [ApiResponses::class, ...$options->strings('middleware'), AuthenticateApiKey::class],
            'as' => 'shieldon.api.v1.',
        ], static function (Router $router) use ($can): void {
            $ip = '[0-9A-Fa-f:.]{2,45}';
            $providers = array_keys(EdgeSetup::DRIVERS);

            $router->get('key', [Api\KeyController::class, 'show'])->name('key');
            $router->get('openapi.json', [Api\KeyController::class, 'openApi'])->name('openapi');
            $router->get('dashboard', Panel\DashboardController::class)->middleware($can('dashboard:view'))->name('dashboard');
            $router->get('rules', [Panel\RuleController::class, 'index'])->middleware($can('rules:view'))->name('rules.index');
            $router->post('rules', [Panel\RuleController::class, 'store'])->middleware($can('rules:create'))->name('rules.store');
            $router->get('rules/{ip}', [Panel\RuleController::class, 'show'])->where('ip', $ip)->middleware($can('rules:view'))->name('rules.show');
            $router->put('rules/{ip}', [Panel\RuleController::class, 'update'])->where('ip', $ip)->middleware($can('rules:update'))->name('rules.update');
            $router->delete('rules/{ip}', [Panel\RuleController::class, 'destroy'])->where('ip', $ip)->middleware($can('rules:delete'))->name('rules.destroy');
            $router->get('logs', Panel\LogController::class)->middleware($can('logs:view'))->name('logs');
            $router->get('audit', Panel\AuditController::class)->middleware($can('audit:view'))->name('audit');
            $router->get('edge', [Panel\EdgeController::class, 'show'])->middleware($can('edge:view'))->name('edge');
            $router->post('edge/test/{provider}', [Panel\EdgeController::class, 'test'])
                ->whereIn('provider', $providers)
                ->middleware([$can('edge:test'), ThrottleRequests::class.':10,1,shieldon-api-edge-test'])
                ->name('edge.test');
            $router->post('edge/sync', [Panel\EdgeController::class, 'sync'])
                ->middleware([$can('edge:sync'), ThrottleRequests::class.':6,1,shieldon-api-edge-sync'])
                ->name('edge.sync');
            $router->get('edge/blocklist/{provider}', [Panel\EdgeBlocklistController::class, 'show'])
                ->whereIn('provider', $providers)
                ->middleware($can('edge:view'))
                ->name('edge.blocklist.show');
            $router->post('edge/blocklist', [Panel\EdgeBlocklistController::class, 'store'])->middleware($can('edge:create'))->name('edge.blocklist.store');
            $router->post('edge/blocklist/remove', [Panel\EdgeBlocklistController::class, 'remove'])->middleware($can('edge:delete'))->name('edge.blocklist.remove');
            $router->get('settings', [Panel\SettingsController::class, 'show'])->middleware($can('settings:view'))->name('settings');
            $router->get('system', [Panel\SystemController::class, 'show'])->middleware($can('system:view'))->name('system');
            // Anything else: a 404 in the API's shape, not the app's page.
            $router->any('{path}', [Api\KeyController::class, 'missing'])->where('path', '.*')->name('missing');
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

        // The components built in the panel: read on every request, from the
        // settings cache store, like the settings (ComponentStore).
        $this->app->singletonIf(ComponentRepository::class, static function (Application $app): ComponentRepository {
            $config = $app->make(Config::class);
            $database = DatabaseOptions::from($config);
            $settings = Options::from($config, 'settings');
            $ttl = $settings->int('cache_ttl', 3600);
            $store = $settings->nullableString('cache_store');

            return new ComponentStore(
                $app->make(ConnectionResolverInterface::class),
                $app->make(Clock::class),
                $ttl < 1 ? null : $app->make(CacheFactory::class)->store($store === '' ? null : $store),
                $ttl,
                $database->connection,
                $database->table('components'),
            );
        });

        $this->app->singletonIf(LogoStore::class, function (Application $app): LogoStore {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new LogoStore($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('files'));
        });

        // The panel's own accounts and their second factor.
        $this->app->singletonIf(AccountStore::class, static function (Application $app): AccountStore {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new AccountStore($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('users'));
        });
        $this->app->singletonIf(ApiKeyStore::class, static function (Application $app): ApiKeyStore {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new ApiKeyStore($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('api_keys'));
        });
        $this->app->singletonIf(ApprovalStore::class, static function (Application $app): ApprovalStore {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new ApprovalStore($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('approvals'));
        });
        // Who changed what in the panel, and every sign-in.
        $this->app->singletonIf(AuditStore::class, static function (Application $app): AuditStore {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new AuditStore($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('audit'));
        });
        $this->app->singletonIf(TwoFactorPolicy::class, static function (Application $app): TwoFactorPolicy {
            $database = DatabaseOptions::from($app->make(Config::class));

            return new TwoFactorPolicy($app->make(ConnectionResolverInterface::class), $database->connection, $database->table('files'));
        });
        $this->app->singletonIf(TwoFactor::class, static function (Application $app): TwoFactor {
            $name = $app->make(Config::class)->get('app.name');

            return new TwoFactor(
                $app->make(AccountStore::class),
                $app->make(SecretBox::class),
                $app->make(Clock::class),
                is_string($name) && trim($name) !== '' ? 'Shieldon ('.trim($name).')' : 'Shieldon',
            );
        });

        // config/shieldon.php with the settings stored at run time over it.
        // Bind your own SettingsSchema (SettingsSchema::defaults()->with(...))
        // to add settings.
        $this->app->singletonIf(SettingsSchema::class, static fn (): SettingsSchema => SettingsSchema::defaults());
        // Whichever schema is bound, its alert events take the panel's own
        // too: an API key's write waiting for approval, which the
        // configuration lists by default.
        $this->app->extend(SettingsSchema::class, static function (SettingsSchema $schema): SettingsSchema {
            if (! $schema->has('notifications.events')) {
                return $schema;
            }

            $events = $schema->setting('notifications.events');

            return in_array(AlertNotifier::APPROVAL_REQUESTED, $events->choices, true) ? $schema : $schema->with(new Setting(
                $events->key,
                $events->type,
                $events->min,
                $events->max,
                $events->pattern,
                [...$events->choices, AlertNotifier::APPROVAL_REQUESTED],
            ));
        });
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
            throw new InvalidConfig(sprintf('shieldon.%s.cache_store must be a store name or null.', $section));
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
        $this->app->singletonIf(TrapFile::class, static fn (Application $app): TrapFile => StageFactory::trapFile($app->make(Config::class)));
        $this->app->singletonIf(HoneypotRule::class, fn (Application $app): HoneypotRule => $factory($app)->honeypotRule(
            $app->make(TrapFile::class),
            self::crawlersCheckedBefore($app->make(PipelineLayout::class), BuiltinStages::HONEYPOT),
        ));
        // The catalogue the probes stage and the global middleware
        // (CatchProbes) share, compiled once per container.
        $this->app->singletonIf(ProbeCatalogue::class, fn (Application $app): ProbeCatalogue => $factory($app)->probeCatalogue());
        $this->app->singletonIf(AppRoutes::class, static fn (Application $app): AppRoutes => new RouterPaths($app->make(Router::class)));
        $this->app->singletonIf(ProbeRule::class, fn (Application $app): ProbeRule => $factory($app)->probeRule(
            $app->make(ProbeCatalogue::class),
            $app->make(AppRoutes::class),
            self::crawlersCheckedBefore($app->make(PipelineLayout::class), BuiltinStages::PROBES),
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

    /**
     * Whether the trusted crawlers' stage runs before the stage $id (the
     * honeypot, the probes), so a crawler reaching it unverified is one
     * that stage could not check.
     */
    private static function crawlersCheckedBefore(PipelineLayout $layout, string $id): bool
    {
        $order = array_flip($layout->ids());

        return $layout->isEnabled(BuiltinStages::TRUSTED_BOTS)
            && isset($order[BuiltinStages::TRUSTED_BOTS], $order[$id])
            && $order[BuiltinStages::TRUSTED_BOTS] < $order[$id];
    }

    /**
     * shieldon.probes.catch_unrouted: CatchProbes at the end of the
     * global middleware, so a probe no route serves (a 404) reaches the
     * firewall, and on the router's RouteMatched, so a probe a catch-all
     * route took is answered before that route runs. The middleware is
     * pushed once, whenever the HTTP kernel is resolved (it usually is
     * before the providers boot); an app without the framework's HTTP
     * kernel gets none, and the doctor says so.
     */
    private function catchUnroutedProbes(): void
    {
        if (! Options::from($this->app->make(Config::class), 'probes')->bool('catch_unrouted', true)) {
            return;
        }

        $this->callAfterResolving(HttpKernel::class, static function (mixed $kernel): void {
            if ($kernel instanceof FoundationHttpKernel) {
                $kernel->pushMiddleware(CatchProbes::class);
            }
        });
        // Resolved from the container of the request (Octane's sandbox),
        // not the one the dispatcher was built with, whose singletons
        // would outlive a change of the settings.
        $this->app->make(Events::class)->listen(RouteMatched::class, static function (RouteMatched $event): void {
            Container::getInstance()->make(CatchProbes::class)->routeMatched($event);
        });
    }
}
