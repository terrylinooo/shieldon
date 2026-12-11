<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Closure;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Schema\Builder;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\ProxyRanges;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ClosedGate;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Shieldon\Laravel\Http\Panel\PanelAssets;
use Shieldon\Laravel\Http\Panel\PanelLogo;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Notifications\AlertRoutes;
use Shieldon\Laravel\Notifications\FirewallAlert;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Checks what the firewall needs before it meets a visitor: the tables,
 * the settings, the stages, the counter store and the CAPTCHA driver.
 * Each of them, broken, fails requests or the first challenge instead.
 */
final class DoctorCommand extends Command
{
    /**
     * The columns each table must have, as the migration creates them.
     */
    private const COLUMNS = [
        'rules' => ['ip', 'type', 'reason', 'created_at', 'expires_at', 'attempts', 'last_attempt_at'],
        'logs' => ['id', 'ip', 'action', 'reason', 'detail', 'method', 'path', 'user_agent', 'occurred_at'],
        'settings' => ['name', 'value'],
    ];

    /** @var string */
    protected $signature = 'shieldon:doctor
        {--edge : Also ask each edge firewall for its list, to check that it answers and the credentials may read it}';

    /** @var string */
    protected $description = 'Check that the Shieldon tables, settings, stages, counters, CAPTCHA, alerts, edge firewalls and panel work';

    /**
     * Days after which the edge ranges in use are called old.
     */
    public const RANGES_MAX_AGE_DAYS = 90;

    private const SCALING = 'docs/3.x/SCALING.md';

    private bool $failed = false;

    public function handle(Container $app, Config $config): int
    {
        $this->failed = false;
        $tables = $this->checkTables($app, $config);
        // The settings in force are read from the settings table; what
        // needs them cannot be checked without it.
        $skip = ($tables['settings'] ?? false) ? null : 'needs the settings table';

        $this->check('Settings (config/shieldon.php and stored settings)', function () use ($app): string {
            $app->make(SettingsLoader::class)->load();

            return 'valid';
        }, $skip);

        $this->checkStoredSecrets($app, $skip);

        $this->check('Inspection stages', function () use ($app, $config): string {
            $app->make(InspectionPipeline::class);
            $stages = $config->get('shieldon.stages');

            return sprintf('%d built', is_array($stages) ? count($stages) : 0);
        }, $skip);

        $this->checkCounters($app, $config);
        $this->checkCaptcha($app, $skip);
        try {
            $edge = $app->make(EdgeSetup::class);
            $edgeEnabled = $edge->enabled();
            $edgeQueue = $edgeEnabled && $edge->syncOnChange();
        } catch (Throwable) {
            // checkEdge() reports the malformed section.
            $edgeEnabled = $edgeQueue = false;
        }

        $this->checkSharedState($config, $edgeEnabled);
        $this->checkQueue($config, $edgeQueue);
        $this->checkAlerts($app, $config);
        $this->checkEdge($app, (bool) $this->option('edge'));
        $this->checkTrustedProxies($app, $config);
        $this->checkPanel($app, $config);

        if ($this->failed) {
            $this->newLine();
            $this->components->error('Shieldon is not ready. Fix the failures above.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->components->info('Shieldon is ready.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, bool> Whether each table (rules, logs, settings) works.
     */
    private function checkTables(Container $app, Config $config): array
    {
        $ok = [];

        try {
            $database = DatabaseOptions::from($config);
        } catch (Throwable $e) {
            $this->report('Database configuration', 'FAIL', $e->getMessage());

            return [];
        }

        $failsClosed = in_array(RuleListRule::class, (array) $config->get('shieldon.stages', []), true);

        foreach (array_keys(self::COLUMNS) as $key) {
            $table = $database->table($key);

            $ok[$key] = $this->check(sprintf('Table %s (%s)', $table, $key), function () use ($app, $database, $key, $table): string {
                $repository = match ($key) {
                    'rules' => $app->make(RuleRepository::class),
                    'logs' => $app->make(LogRepository::class),
                    'settings' => $app->make(SettingsRepository::class),
                };
                $eloquent = $repository instanceof EloquentRuleRepository
                    || $repository instanceof EloquentLogRepository
                    || $repository instanceof EloquentSettingsRepository;

                if ($eloquent) {
                    $this->assertMigrated($app->make(ConnectionResolverInterface::class)->connection($database->connection)->getSchemaBuilder(), $key, $table);
                }

                // Read through the repository, as the firewall does.
                match (true) {
                    $repository instanceof RuleRepository => $repository->count(),
                    $repository instanceof LogRepository => $repository->count(new LogQuery(limit: 1)),
                    default => $repository->all(),
                };

                return $eloquent ? 'ready' : sprintf('custom %s, readable', get_debug_type($repository));
            });

            if (! $ok[$key] && $key === 'rules' && $failsClosed) {
                $this->report('', 'FAIL', 'RuleListRule is in shieldon.stages, so every request fails with a database error until this is fixed');
            }

            if (! $ok[$key] && $key === 'settings') {
                $this->report('', 'FAIL', 'the firewall reads its settings from this table, so every request through the shieldon middleware fails until this is fixed, whatever the stages');
            }
        }

        return $ok;
    }

    /**
     * @param  key-of<self::COLUMNS>  $key
     */
    private function assertMigrated(Builder $schema, string $key, string $table): void
    {
        if (! $schema->hasTable($table)) {
            throw new RuntimeException('missing: run "php artisan migrate" (publish the migrations first with shieldon:install)');
        }

        $missing = [];

        foreach (self::COLUMNS[$key] as $column) {
            if (! $schema->hasColumn($table, $column)) {
                $missing[] = $column;
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(sprintf('not migrated: columns %s are missing', implode(', ', $missing)));
        }
    }

    private function checkCounters(Container $app, Config $config): void
    {
        // Resolved once, inside the check: a cache store that is not
        // defined fails here, and the rest of the checks still run.
        $counters = null;

        $this->check('Counter store', function () use ($app, &$counters): string {
            $counters = $app->make(CounterStore::class);
            $key = 'shieldon:doctor:'.bin2hex(random_bytes(8));
            $value = $counters->increment($key, 60);
            $counters->forget($key);

            if ($value !== 1) {
                throw new RuntimeException(sprintf('a new counter started at %d instead of 1', $value));
            }

            return get_debug_type($counters);
        });

        if ($counters instanceof CacheCounterStore) {
            [$store, $driver] = self::cacheDriver($config, Options::from($config, 'counters')->nullableString('cache_store'));

            if ($driver === 'array') {
                $this->report('Counter cache store', 'WARN', sprintf(
                    '"%s" uses the array driver, which forgets everything after each request: no filter trips under PHP-FPM',
                    $store,
                ));
            }

            if ($driver === 'file') {
                $this->report('Counter cache store', 'WARN', sprintf(
                    '"%s" uses the file driver, so each server counts on its own: requests spread over servers slip under the limits. Fine on a single server (%s)',
                    $store,
                    self::SCALING,
                ));
            }
        }
    }

    /**
     * What must be shared when the site runs on several servers: the
     * settings cache and the edge sync's lock. A single server is fine
     * without, so these are warnings. The session driver is not: the
     * session filters count by the id in the session cookie, which
     * Laravel keeps on every server that can decrypt it (one APP_KEY).
     */
    private function checkSharedState(Config $config, bool $edge): void
    {
        $settings = Options::from($config, 'settings');
        [$store, $driver] = self::cacheDriver($config, $settings->nullableString('cache_store'));

        // The array store caches nothing, so every request reads the table.
        if ($driver === 'file' && $settings->int('cache_ttl', 3600) > 0) {
            $this->report('Settings cache store', 'WARN', sprintf(
                '"%s" uses the file driver: a change in the panel reaches the other servers only when their cache expires. Fine on a single server (%s)',
                $store,
                self::SCALING,
            ));
        }

        if ($edge) {
            [$store, $driver] = self::cacheDriver($config, Options::from($config, 'edge')->nullableString('lock_store'));

            match ($driver) {
                'array' => $this->report('Edge sync lock store', 'WARN', sprintf(
                    '"%s" uses the array driver, which locks within one process only: the command and the queued job may sync at once (%s)',
                    $store,
                    self::SCALING,
                )),
                'file' => $this->report('Edge sync lock store', 'WARN', sprintf(
                    '"%s" uses the file driver, which locks on one server only: two servers may sync at once. Fine on a single server (%s)',
                    $store,
                    self::SCALING,
                )),
                default => null,
            };
        }
    }

    /**
     * The name of a cache store (the default one when $store is empty)
     * and its driver.
     *
     * @return array{string, mixed}
     */
    private static function cacheDriver(Config $config, ?string $store): array
    {
        $name = $store === null || $store === '' ? $config->get('cache.default') : $store;

        return is_string($name) ? [$name, $config->get('cache.stores.'.$name.'.driver')] : ['default', null];
    }

    private function checkCaptcha(Container $app, ?string $skip): void
    {
        $this->check('CAPTCHA driver', function () use ($app): string {
            $manager = $app->make(CaptchaManager::class);
            $driver = $manager->getDefaultDriver();

            // Rendering a form draws the image or checks the keys, as the
            // first challenged visitor would.
            $manager->captcha()->form(new Visitor('127.0.0.1'), new FormOptions('en'));

            return $driver;
        }, $skip);
    }

    private function checkQueue(Config $config, bool $edge): void
    {
        $queues = ['logs' => 'Log queue', 'notifications' => 'Notification queue'];

        if ($edge) {
            $queues['edge'] = 'Edge sync queue';
        }

        foreach ($queues as $section => $label) {
            $connection = $config->get(sprintf('shieldon.%s.queue.connection', $section));
            $connection = is_string($connection) && $connection !== '' ? $connection : $config->get('queue.default');
            $driver = is_string($connection) ? $config->get(sprintf('queue.connections.%s.driver', $connection)) : null;

            if ($driver === 'sync') {
                $this->report($label, 'WARN', sprintf('"%s" runs jobs during the request; use a queued connection in production', $connection));

                if ($section === 'notifications') {
                    // No delayed job there: the next ban of the kind sends the summary.
                    $this->report('Alert summaries', 'WARN', 'wait for the next ban of their kind');
                }
            } else {
                $this->report($label, 'OK', is_string($connection) ? $connection : 'default');
            }
        }

        $notification = $config->get('shieldon.notifications.notification');

        if ($notification !== null && (! is_string($notification) || ! is_a($notification, FirewallAlert::class, true))) {
            $this->report('Notification class', 'FAIL', sprintf('shieldon.notifications.notification must be %s or a subclass of it', FirewallAlert::class));
        }

    }

    /**
     * Builds Core's senders from the webhook routes, as an alert would, so
     * a malformed URL, token or chat id shows here and not as a failed
     * job; and the throttle, so a window out of range does too. Nothing is
     * sent: shieldon:alert-test does that. The routes' values are never
     * shown.
     */
    private function checkAlerts(Container $app, Config $config): void
    {
        $routes = null;

        $ok = $this->check('Alert routes', function () use ($config, &$routes): string {
            $routes = AlertRoutes::configured(Options::from($config, 'notifications')->section('routes')->all());

            return $routes === [] ? 'none set: no alerts are sent' : implode(', ', array_keys($routes));
        });

        if ($ok && is_array($routes)) {
            $failures = [];
            $channels = $app->make(AlertRoutes::class)->channels($routes, static function (Throwable $e, string $channel) use (&$failures): void {
                $failures[$channel] = $e;
            });

            foreach ($channels->names() as $channel) {
                $this->report(sprintf('Alert route %s', $channel), 'OK', 'valid (php artisan shieldon:alert-test sends a test)');
            }

            foreach ($failures as $channel => $e) {
                $this->report(sprintf('Alert route %s', $channel), 'FAIL', AlertRoutes::describe($e));
            }
        }

        $this->check('Alert throttle', function () use ($app): string {
            $throttle = $app->make(AlertNotifier::class)->throttle();

            return $throttle === null
                ? 'off: every alert is sent'
                : sprintf('one alert per kind every %d seconds, then a summary', $throttle->window);
        });
    }

    /**
     * The credentials stored from the panel are sealed with APP_KEY: after
     * the key changes (and the old one is not in APP_PREVIOUS_KEYS) they
     * cannot be opened and must be entered again. Only their keys are
     * named, never a value.
     */
    private function checkStoredSecrets(Container $app, ?string $skip): void
    {
        if ($skip !== null) {
            return;
        }

        try {
            $settings = $app->make(SettingsLoader::class)->load();
        } catch (Throwable) {
            // The settings check above reports it.
            return;
        }

        $stored = [];

        foreach ($app->make(SettingsSchema::class)->all() as $key => $setting) {
            if ($setting->type === SettingType::Secret && $settings->isStored($key) && $settings->get($key) !== null) {
                $stored[] = $key;
            }
        }

        if ($stored === []) {
            return;
        }

        $this->check('Stored credentials', static function () use ($app, $settings, $stored): string {
            $unreadable = [];

            foreach ($stored as $key) {
                try {
                    $settings->secret($key, $app->make(SecretBox::class));
                } catch (UnreadableSecret) {
                    $unreadable[] = $key;
                }
            }

            if ($unreadable !== []) {
                throw new RuntimeException(sprintf(
                    'cannot be decrypted, so APP_KEY changed since they were stored: %s. Enter them again on the panel\'s Edge firewalls page, or list the old key in APP_PREVIOUS_KEYS',
                    implode(', ', $unreadable),
                ));
            }

            return sprintf('%d encrypted with APP_KEY and readable', count($stored));
        });
    }

    /**
     * The edge firewalls in shieldon.edge: each listed driver is built
     * from its settings, so a missing or malformed credential shows here;
     * with --edge each is asked for its list (read only), which shows an
     * unreachable API or a missing permission. Credentials are never shown.
     */
    private function checkEdge(Container $app, bool $reach): void
    {
        $setup = $app->make(EdgeSetup::class);
        $drivers = null;

        $ok = $this->check('Edge firewalls', function () use ($setup, &$drivers): string {
            $drivers = $setup->drivers();

            return $drivers === [] ? 'none configured (shieldon.edge.drivers)' : implode(', ', $drivers);
        });

        if (! $ok || $drivers === []) {
            return;
        }

        try {
            [$built, $failed] = $setup->providers();
        } catch (Throwable $e) {
            $this->report('Edge providers', 'FAIL', $e->getMessage());

            return;
        }

        foreach ($failed as $name => $message) {
            $this->report(sprintf('Edge %s', $name), 'FAIL', $message);
        }

        foreach ($built as $name => $edge) {
            if (! $reach) {
                $this->report(sprintf('Edge %s', $name), 'OK', sprintf('%s, credentials set (--edge asks it for its list)', $edge->provider()));

                continue;
            }

            $this->check(sprintf('Edge %s', $name), static function () use ($edge): string {
                try {
                    $held = $edge->read()->count();
                } catch (Throwable $e) {
                    throw new RuntimeException(EdgeSetup::describe($e));
                }

                return sprintf('%s answered: %d %s held', $edge->provider(), $held, $held === 1 ? 'entry' : 'entries');
            });
        }

        $this->check('Edge exclusions and cap', function () use ($setup): string {
            try {
                $setup->desired();
            } catch (Throwable $e) {
                throw new RuntimeException(EdgeSetup::describe($e));
            }

            return sprintf('at most %d bans per provider', Options::of($setup->settings(), 'edge')->int('max_entries', 1000));
        });

        if ($setup->dryRun()) {
            $this->report('Edge dry run', 'WARN', 'shieldon.edge.dry_run is on: syncs only report what they would change');
        }

        try {
            $syncs = $app->make(EdgeStateRepository::class)->syncs();
        } catch (Throwable) {
            $this->report('Edge sync state', 'WARN', 'cannot be read, so the panel shows no sync: run "php artisan migrate"');

            return;
        }

        if ($syncs === []) {
            $this->report('Edge sync state', 'WARN', 'no sync yet: run "php artisan shieldon:edge-sync" and schedule it');
        }

        foreach ($syncs as $sync) {
            $this->report(
                sprintf('Edge last sync %s', $sync->name),
                $sync->succeeded() ? 'OK' : 'WARN',
                sprintf('%s UTC%s', $sync->syncedAt->format('Y-m-d H:i:s'), $sync->error === null ? '' : ': '.$sync->error),
            );
        }
    }

    /**
     * The edge network the client IP is read behind
     * (shieldon.trusted_proxies), and how old its ranges are.
     */
    private function checkTrustedProxies(Container $app, Config $config): void
    {
        $options = Options::from($config, 'trusted_proxies');
        $preset = trim((string) $options->nullableString('preset'));

        if ($preset === '') {
            $this->report('Trusted proxy preset', 'OK', 'none: the client IP is Request::ip() (TrustProxies)');

            return;
        }

        $ranges = null;

        $ok = $this->check('Trusted proxy preset', function () use ($app, $config, $preset, &$ranges): string {
            $store = $app->make(EdgeRangesStore::class);
            VisitorFactory::fromConfig($config, $store);
            $edge = TrustedEdge::fromName($preset);
            $ranges = $store->ranges($edge);

            return sprintf('%s, client IP from %s, %d ranges published %s (%s)', $edge->label(), $edge->header(), count($ranges->ranges), $ranges->updated, $ranges->refreshed ? 'refreshed, shared by every server' : 'shipped with Shieldon');
        });

        if (trim((string) $options->nullableString('ranges_path')) !== '') {
            $this->report('Trusted proxy ranges', 'WARN', 'shieldon.trusted_proxies.ranges_path is no longer read: run "php artisan shieldon:edge-ranges", which stores the ranges in the database (UPGRADE.md)');
        }

        if (! $ok || ! $ranges instanceof ProxyRanges) {
            return;
        }

        if ($ranges->problem !== null) {
            $this->report('Trusted proxy ranges', 'WARN', $ranges->problem);
        }

        $published = DateTimeImmutable::createFromFormat('!Y-m-d', $ranges->updated);
        $now = $app->make(Clock::class)->now();

        if ($ranges->edge !== TrustedEdge::Google && $published !== false && $now->getTimestamp() - $published->getTimestamp() > self::RANGES_MAX_AGE_DAYS * 86400) {
            $this->report('Trusted proxy ranges', 'WARN', sprintf('older than %d days: run "php artisan shieldon:edge-ranges" and schedule it weekly', self::RANGES_MAX_AGE_DAYS));
        }
    }

    private function checkPanel(Container $app, Config $config): void
    {
        if (! Options::from($config, 'panel')->bool('enabled', true)) {
            $this->report('Admin panel', 'OK', 'turned off');

            return;
        }

        $this->check('Admin panel dashboard', function () use ($config): string {
            $days = Options::from($config, 'panel')->int('dashboard_days', 7);

            if ($days < 1 || $days > Dashboard::MAX_DAYS) {
                throw new InvalidArgumentException(sprintf('shieldon.panel.dashboard_days must be between 1 and %d, %d given', Dashboard::MAX_DAYS, $days));
            }

            return sprintf('counts %d %s', $days, $days === 1 ? 'day' : 'days');
        });

        $this->checkPanelAuth($app, $config);
        $this->checkLogo($app, $config);

        $assets = $app->make(PanelAssets::class);
        $publish = 'run "php artisan vendor:publish --tag=shieldon-assets --force"';

        match (true) {
            ! $assets->isPublished() => $this->report('Admin panel files', 'WARN', 'not published: '.$publish),
            $assets->isStale() => $this->report('Admin panel files', 'WARN', 'out of date: '.$publish),
            default => $this->report('Admin panel files', 'OK', 'published'),
        };
    }

    /**
     * Who may sign in: Shieldon's accounts need their table and an Owner,
     * and no "auth" of the app in front; gate mode needs the app's
     * viewShieldon gate.
     */
    private function checkPanelAuth(Container $app, Config $config): void
    {
        try {
            $mode = PanelAuth::modeOf($config);
        } catch (InvalidArgumentException $e) {
            $this->report('Admin panel sign-in', 'FAIL', $e->getMessage());

            return;
        }

        if ($mode === PanelAuthMode::Gate) {
            $gate = $app->make(Gate::class);
            $defined = ! ClosedGate::is($gate->abilities()[PanelAuth::ABILITY] ?? ClosedGate::callback());
            $abilities = count(array_filter(array_keys($gate->abilities()), static fn (string $ability): bool => str_starts_with($ability, 'shieldon:')));

            $defined
                ? $this->report('Admin panel sign-in', 'OK', sprintf('gate mode, the app\'s users through viewShieldon%s', $abilities === 0 ? ', every permission' : sprintf(', %d shieldon:* gates', $abilities)))
                : $this->report('Admin panel sign-in', 'FAIL', 'shieldon.panel.auth is "gate" but the app does not define the viewShieldon gate, so no one can open the panel');

            return;
        }

        try {
            $owner = $app->make(Accounts::class)->hasOwner();
        } catch (Throwable) {
            $this->report('Admin panel sign-in', 'FAIL', 'the users table cannot be read, so no one can sign in: run "php artisan migrate"');

            return;
        }

        $owner
            ? $this->report('Admin panel sign-in', 'OK', sprintf('Shieldon accounts, sessions end after %d idle minutes', PanelAuth::sessionMinutesOf($config)))
            : $this->report('Admin panel sign-in', 'WARN', 'no Owner yet, so no one can sign in: run "php artisan shieldon:admin create"');

        // An app's "auth" in front of Shieldon's own login page sends
        // everyone to the app's login first (the old advice for gate mode).
        $auth = array_filter(Options::from($config, 'panel')->strings('middleware'), static fn (string $name): bool => $name === 'auth' || str_starts_with($name, 'auth:'));

        if ($auth !== []) {
            $this->report('Admin panel middleware', 'WARN', sprintf('"%s" is in shieldon.panel.middleware, so the app\'s login comes before the panel\'s own: remove it, or set shieldon.panel.auth to "gate" to use the app\'s users', implode('", "', $auth)));
        }
    }

    /**
     * The panel's logo. Neither problem stops the firewall or the panel,
     * which shows Shieldon's logo instead, so both are warnings.
     */
    private function checkLogo(Container $app, Config $config): void
    {
        try {
            $stored = $app->make(LogoStore::class)->get() !== null;
        } catch (Throwable) {
            $this->report('Admin panel logo', 'WARN', 'the files table cannot be read, so a logo cannot be uploaded: run "php artisan migrate"');

            return;
        }

        $this->check('Admin panel logo', function () use ($app, $config, $stored): string {
            $url = $app->make(PanelLogo::class)->configured();

            if ($url === null && trim((string) Options::from($config, 'panel')->nullableString('logo')) !== '') {
                $this->report('Admin panel logo', 'WARN', 'shieldon.panel.logo must be an http(s) URL or a path under public/; it is ignored');
            }

            return match (true) {
                $stored => 'uploaded on the Settings screen',
                $url !== null => 'shieldon.panel.logo',
                default => 'Shieldon\'s own',
            };
        });
    }

    /**
     * Run a check and report it. A check that needs something already
     * failed is skipped with $skip as the reason.
     *
     * @param  Closure(): string  $check  Returns a short detail; throws on failure.
     */
    private function check(string $label, Closure $check, ?string $skip = null): bool
    {
        if ($skip !== null) {
            $this->report($label, 'SKIP', $skip);

            return false;
        }

        try {
            $this->report($label, 'OK', $check());

            return true;
        } catch (Throwable $e) {
            $this->report($label, 'FAIL', $e->getMessage());

            return false;
        }
    }

    private function report(string $label, string $status, string $detail): void
    {
        if ($status === 'FAIL') {
            $this->failed = true;
        }

        $color = match ($status) {
            'OK' => 'green',
            'WARN', 'SKIP' => 'yellow',
            default => 'red',
        };

        $this->components->twoColumnDetail(
            $label === '' ? '  '.$detail : sprintf('%s <fg=gray>%s</>', $label, $detail),
            sprintf('<fg=%s;options=bold>%s</>', $color, $status),
        );
    }
}
