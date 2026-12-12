<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Firewall;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Agents\McpEndpoint;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Shieldon\Laravel\Enums\StorageStatus;
use Shieldon\Laravel\Http\Api\ApiEndpoint;
use Shieldon\Laravel\Inspection\PipelineCatalog;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;
use Throwable;

/**
 * What the panel's System page shows: how this install is set up (the
 * versions, the environment, the switches config/shieldon.php and its
 * environment variables hold, whether the configuration and the routes
 * are cached) and whether it is healthy (the doctor's checks).
 *
 * Read only. Each row says where its value comes from (the config key,
 * the environment variable that sets it, read from the configuration
 * file by ConfigVariables, and the panel page where it can be edited),
 * never how to write it.
 *
 * Secrets never leave: a credential, APP_KEY, a token, a webhook URL or
 * a URL with a password in it is only "set" or "not set", and as a
 * second line the text the health checks quote from outside (exception
 * messages, providers' errors) is scrubbed of the secret values the
 * configuration and the stored credentials hold.
 */
final readonly class SystemReport
{
    /** What a scrubbed secret is replaced with. */
    public const HIDDEN = '[hidden]';

    /** A key's last part that names a secret (api_token, secret_key, client_secret, credentials...). */
    private const SECRET_KEY = '/secret|token|password|passwd|credential|private|dsn|webhook|(^|_)key(_|$)/i';

    /** Under these keys every value is a secret: the alert routes are webhook URLs, tokens and addresses. */
    private const SECRET_SECTIONS = ['notifications.routes.'];

    /** The panel pages a row can link to. */
    public const PAGE_SETTINGS = 'settings';

    public const PAGE_EDGE = 'edge';

    public const PAGE_USERS = 'users';

    public const PAGE_API_KEYS = 'api_keys';

    public const PAGE_COMPONENTS = 'components';

    public function __construct(
        private Application $app,
        private Config $config,
        private ConfigVariables $variables,
        private Doctor $doctor,
        private McpEndpoint $mcp,
        private ApiEndpoint $api,
        private SettingsSchema $schema,
        private PipelineCatalog $catalog,
    ) {}

    /**
     * @param  bool  $network  Also run the checks that make network calls (asks each edge firewall for its list).
     * @return array<string, mixed> install, features and variables (rows), storage, health (network, counts, checks) and config_file
     */
    public function toArray(bool $network = false): array
    {
        $env = $this->variables->map();
        $settings = $this->settings();
        $secrets = $this->secretValues($settings);
        $health = $this->doctor->run($network, static fn (string $text): string => str_replace($secrets, self::HIDDEN, $text));

        $report = [
            'install' => $this->install($env),
            'features' => $this->features($env, $settings),
            'variables' => $this->environment($env, $settings),
            'storage' => $this->storage(),
            'health' => [
                'network' => $network,
                'counts' => $health->counts(),
                'checks' => array_map(static fn (HealthCheck $check): array => $check->toArray(), $health->checks()),
            ],
            'config_file' => $this->configFile(),
        ];

        return $this->scrub($report, $secrets);
    }

    /**
     * @param  array<string, string>  $env
     * @return list<array<string, mixed>>
     */
    private function install(array $env): array
    {
        $configCached = $this->app instanceof CachesConfiguration && $this->app->configurationIsCached();
        $routesCached = $this->app instanceof CachesRoutes && $this->app->routesAreCached();
        $mode = $this->authMode();

        return [
            self::row('shieldon', Firewall::VERSION),
            self::row('php', PHP_VERSION),
            self::row('laravel', $this->app->version()),
            self::row('environment', $this->text('app.env'), config: 'app.env', env: 'APP_ENV'),
            self::row('debug', (bool) $this->config->get('app.debug'), 'bool', config: 'app.debug', env: 'APP_DEBUG'),
            self::row('app_key', $this->isSet($this->config->get('app.key')), 'secret', config: 'app.key', env: 'APP_KEY'),
            self::row('panel_path', '/'.trim($this->text('shieldon.panel.path') ?? 'shieldon', '/'), ...$this->source('panel.path', $env)),
            self::row('panel_domain', $this->text('shieldon.panel.domain'), ...$this->source('panel.domain', $env)),
            self::row('auth_mode', $mode === null ? $this->text('shieldon.panel.auth') : $mode->value, 'status', ...$this->source('panel.auth', $env)),
            self::row('session_minutes', $this->config->get('shieldon.panel.session_minutes'), 'number', ...$this->source('panel.session_minutes', $env)),
            self::row('config_cached', $configCached, 'bool', command: $configCached ? 'php artisan config:cache' : null),
            self::row('routes_cached', $routesCached, 'bool', command: $routesCached ? 'php artisan route:cache' : null),
        ];
    }

    /**
     * @param  array<string, string>  $env
     * @return list<array<string, mixed>>
     */
    private function features(array $env, ?Settings $settings): array
    {
        return [
            self::row('firewall', (bool) $this->config->get('shieldon.enabled', true), 'bool', ...$this->source('enabled', $env)),
            self::row('logs', (bool) $this->config->get('shieldon.logs.enabled', true), 'bool', ...$this->source('logs.enabled', $env)),
            $this->setting('log_retention', 'logs.retention_days', 'number', $env, $settings),
            self::row('audit_retention', $this->config->get('shieldon.audit.retention_days'), 'number', config: 'shieldon.audit.retention_days'),
            self::row('rest_api', $this->api->status()->value, 'status', ...$this->source('api.enabled', $env)),
            self::row('rest_api_url', $this->api->url()),
            self::row('mcp', $this->mcp->status()->value, 'status', ...$this->source('mcp.enabled', $env), page: self::PAGE_API_KEYS),
            self::row('mcp_enabled', (bool) $this->config->get('shieldon.mcp.enabled', true), 'bool', ...$this->source('mcp.enabled', $env)),
            self::row('mcp_package', $this->mcp->installed(), 'bool', command: $this->mcp->installed() ? null : 'composer require laravel/mcp'),
            self::row('mcp_url', $this->mcp->url()),
            $this->setting('captcha_driver', 'captcha.driver', 'text', $env, $settings),
            ...$this->pipeline($settings),
            self::row('trusted_proxy', $this->text('shieldon.trusted_proxies.preset'), ...$this->source('trusted_proxies.preset', $env)),
            $this->setting('edge_drivers', 'edge.drivers', 'text', $env, $settings),
            ...$this->edgeProviders(),
            $this->setting('edge_dry_run', 'edge.dry_run', 'bool', $env, $settings),
            ...$this->alertRoutes($env),
            self::row('alert_throttle', $this->alertThrottle(), 'number', ...$this->source('notifications.throttle.window', $env)),
            self::row('two_factor', $this->twoFactor(), 'text', page: self::PAGE_USERS),
            self::row('queue', $this->connection('shieldon.logs.queue.connection', 'queue.default'), ...$this->source('logs.queue.connection', $env)),
        ];
    }

    /**
     * Where each kind of data is kept: the short-lived counters and the
     * settings' copy in a cache store, the rules, logs and settings in
     * the database; each with its store or connection, its driver and
     * whether every server sees the same data. A store the app bound
     * itself is named by its class.
     *
     * @return list<array{id: string, type: string, store: string|null, driver: string|null, table: string|null, class: string|null, status: string, config: string}>
     */
    private function storage(): array
    {
        $counters = $this->custom(CounterStore::class, CacheCounterStore::class);

        try {
            $database = DatabaseOptions::from($this->config);
        } catch (Throwable) {
            // The doctor says what is wrong with the section.
            $database = null;
        }

        $connection = $database->connection ?? $this->text('database.default');
        $databaseDriver = $connection === null ? null : $this->text('database.connections.'.$connection.'.driver');

        $cache = function (string $id, string $section, bool $counts, ?string $class): array {
            $store = $this->connection('shieldon.'.$section.'.cache_store', 'cache.default');
            $driver = $store === null ? null : $this->text('cache.stores.'.$store.'.driver');
            // The database cache driver's own connection, the app's default when unset.
            $on = $driver === 'database' ? ($this->text('cache.stores.'.$store.'.connection') ?? $this->text('database.default')) : null;
            $onDriver = $on === null ? null : $this->text('database.connections.'.$on.'.driver');

            return [
                'id' => $id,
                'type' => 'cache',
                'store' => $store,
                'driver' => $class === null ? $driver : null,
                'table' => null,
                'class' => $class,
                'status' => ($class === null ? StorageStatus::ofCache($driver, $counts, $onDriver) : StorageStatus::Custom)->value,
                'config' => 'shieldon.'.$section.'.cache_store',
            ];
        };

        return [
            $cache('counters', 'counters', true, $counters),
            $this->table('rules', RuleRepository::class, EloquentRuleRepository::class, $database, $connection, $databaseDriver),
            $this->table('logs', LogRepository::class, EloquentLogRepository::class, $database, $connection, $databaseDriver),
            $this->table('settings', SettingsRepository::class, EloquentSettingsRepository::class, $database, $connection, $databaseDriver),
            $cache('settings_cache', 'settings', false, null),
        ];
    }

    /**
     * Where a kind of data the database holds is kept: the connection,
     * its driver and the table, or the class the app bound in place of
     * Shieldon's repository.
     *
     * @param  'rules'|'logs'|'settings'  $id
     * @param  class-string  $contract
     * @param  class-string  $default
     * @return array{id: string, type: string, store: string|null, driver: string|null, table: string|null, class: string|null, status: string, config: string}
     */
    private function table(string $id, string $contract, string $default, ?DatabaseOptions $database, ?string $connection, ?string $driver): array
    {
        $class = $this->custom($contract, $default);

        return [
            'id' => $id,
            'type' => 'database',
            'store' => $class === null ? $connection : null,
            'driver' => $class === null ? $driver : null,
            'table' => $class === null ? $database?->table($id) : null,
            'class' => $class,
            'status' => (match (true) {
                $class !== null => StorageStatus::Custom,
                $database === null => StorageStatus::Undefined,
                default => StorageStatus::ofDatabase($driver),
            })->value,
            'config' => 'shieldon.database.connection',
        ];
    }

    /**
     * The class the app bound for a contract in place of Shieldon's own,
     * or null when it is Shieldon's, or cannot be built (an undefined
     * store: the row then says so, and the doctor why).
     *
     * @param  class-string  $contract
     * @param  class-string  $default
     */
    private function custom(string $contract, string $default): ?string
    {
        try {
            $bound = $this->app->make($contract);
        } catch (Throwable) {
            return null;
        }

        return $bound instanceof $default ? null : $bound::class;
    }

    /**
     * Every key config/shieldon.php reads from the environment, with the
     * value in force (a stored setting over it when there is one).
     *
     * @param  array<string, string>  $env
     * @return list<array<string, mixed>>
     */
    private function environment(array $env, ?Settings $settings): array
    {
        $rows = [];

        foreach ($env as $key => $name) {
            $stored = $settings !== null && $this->schema->has($key) && $settings->isStored($key);
            $value = $stored ? $settings->get($key) : $this->config->get('shieldon.'.$key);

            $rows[] = $this->secret($key, $value)
                ? self::row($name, $this->isSet($value), 'secret', config: 'shieldon.'.$key, env: $name, page: $this->page($key), stored: $stored)
                : self::row($name, self::plain($value), self::kind($value), config: 'shieldon.'.$key, env: $name, page: $this->page($key), stored: $stored);
        }

        return $rows;
    }

    /**
     * The inspection pipeline: how many of its stages are switched on
     * ("9 of 12"), stored when the order or a switch was saved on the
     * Rule components page; and which stages that page switched against
     * shieldon.stages ("on: header; off: cookie"), null when none. Null
     * values when it cannot be read (a malformed shieldon.stages), which
     * the doctor reports.
     *
     * @return list<array<string, mixed>>
     */
    private function pipeline(?Settings $settings): array
    {
        try {
            // A missing components table leaves the components out, as a request does.
            $components = $this->app->make(ComponentRepository::class)->survey()[0];
        } catch (Throwable) {
            $components = [];
        }

        try {
            $layout = $settings !== null ? $this->catalog->layout($settings, $components) : null;
        } catch (Throwable) {
            $layout = null;
        }

        $overrides = $layout?->overrides();
        $switched = $overrides === null ? [] : array_filter([
            $overrides['enabled'] === [] ? null : 'on: '.implode(', ', $overrides['enabled']),
            $overrides['disabled'] === [] ? null : 'off: '.implode(', ', $overrides['disabled']),
        ]);

        return [
            self::row(
                'pipeline',
                $layout === null ? null : sprintf('%d of %d', count($layout->enabled()), count($layout->entries)),
                config: 'shieldon.stages',
                page: self::PAGE_COMPONENTS,
                stored: $layout !== null && $layout->stored,
            ),
            self::row(
                'pipeline_overrides',
                $switched === [] ? null : implode('; ', $switched),
                config: 'shieldon.stages',
                page: self::PAGE_COMPONENTS,
                stored: $switched !== [],
                command: $switched === [] ? null : 'php artisan shieldon:pipeline --reset',
            ),
        ];
    }

    /**
     * A row for a setting that may be stored from the panel.
     *
     * @param  array<string, string>  $env
     * @return array<string, mixed>
     */
    private function setting(string $id, string $key, string $kind, array $env, ?Settings $settings): array
    {
        $stored = $settings !== null && $settings->isStored($key);
        $value = $settings !== null ? $settings->get($key) : $this->config->get('shieldon.'.$key);

        return self::row($id, self::plain($value), $kind, ...$this->source($key, $env), page: $this->page($key), stored: $stored);
    }

    /**
     * Each built-in edge firewall: "off" when it is not listed, "ready"
     * when it is and its settings build a driver, "incomplete" otherwise.
     *
     * @return list<array<string, mixed>>
     */
    private function edgeProviders(): array
    {
        try {
            $setup = $this->app->make(EdgeSetup::class);
            $listed = $setup->drivers();
            [$built] = $listed === [] ? [[]] : $setup->providers();
        } catch (Throwable) {
            $listed = [];
            $built = [];
        }

        $rows = [];

        foreach (array_keys(EdgeSetup::DRIVERS) as $name) {
            $status = match (true) {
                ! in_array($name, $listed, true) => 'off',
                isset($built[$name]) => 'ready',
                default => 'incomplete',
            };

            $rows[] = self::row('edge_'.$name, $status, 'status', page: self::PAGE_EDGE);
        }

        return $rows;
    }

    /**
     * Whether each alert route is set; never its value.
     *
     * @param  array<string, string>  $env
     * @return list<array<string, mixed>>
     */
    private function alertRoutes(array $env): array
    {
        $routes = $this->config->get('shieldon.notifications.routes', []);
        $rows = [];

        foreach (['mail', 'slack', 'discord', 'telegram'] as $channel) {
            $route = is_array($routes) ? ($routes[$channel] ?? null) : null;
            $set = is_array($route) ? $this->isSet($route['token'] ?? null) && $this->isSet($route['chat_id'] ?? null) : $this->isSet($route);
            $key = 'notifications.routes.'.$channel.($channel === 'telegram' ? '.token' : '');

            $rows[] = self::row('alert_'.$channel, $set, 'secret', ...$this->source($key, $env));
        }

        return $rows;
    }

    /**
     * The throttle window in force, in seconds, as AlertNotifier reads it
     * (an environment variable is a string: "0" turns it off, "" is the
     * default), or null when every alert is sent. The value as it is
     * when it cannot be read: the health checks say why.
     */
    private function alertThrottle(): mixed
    {
        try {
            return $this->app->make(AlertNotifier::class)->throttle()?->window;
        } catch (Throwable) {
            return self::plain($this->config->get('shieldon.notifications.throttle.window'));
        }
    }

    private function twoFactor(): ?string
    {
        if ($this->authMode() !== PanelAuthMode::Shieldon) {
            return null;
        }

        try {
            $roles = $this->app->make(TwoFactorPolicy::class)->roles();
        } catch (Throwable) {
            return null;
        }

        return implode(', ', array_map(static fn (Role $role): string => $role->value, $roles));
    }

    private function authMode(): ?PanelAuthMode
    {
        try {
            return PanelAuth::modeOf($this->config);
        } catch (Throwable) {
            return null;
        }
    }

    private function settings(): ?Settings
    {
        try {
            return $this->app->make(SettingsLoader::class)->load();
        } catch (Throwable) {
            // The health checks say why.
            return null;
        }
    }

    /**
     * The file the variables were read from, relative to the app.
     */
    private function configFile(): ?string
    {
        $file = $this->variables->file();

        if ($file === null) {
            return null;
        }

        $real = realpath($file);
        $base = rtrim($this->app->basePath(), '/').'/';

        return $real !== false && str_starts_with($real, $base) ? substr($real, strlen($base)) : 'vendor/shieldon/shieldon/config/shieldon.php';
    }

    /**
     * The name of a connection or store, or the default one's.
     */
    private function connection(string $key, string $default): ?string
    {
        $name = $this->text($key);

        return $name ?? $this->text($default);
    }

    private function text(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function isSet(mixed $value): bool
    {
        return is_array($value) ? $value !== [] : $value !== null && $value !== '' && $value !== false;
    }

    /**
     * Whether a key of config/shieldon.php holds a secret, or its value
     * carries one (a URL with a password in it).
     */
    private function secret(string $key, mixed $value): bool
    {
        if ($this->schema->has($key) && $this->schema->setting($key)->type === SettingType::Secret) {
            return true;
        }

        foreach (self::SECRET_SECTIONS as $section) {
            if (str_starts_with($key, $section)) {
                return true;
            }
        }

        $parts = explode('.', $key);

        return preg_match(self::SECRET_KEY, end($parts)) === 1
            || (is_string($value) && preg_match('#^[a-z][a-z0-9+.-]*://[^/@\s]*@#i', $value) === 1);
    }

    /**
     * The panel page a stored setting is edited on: the edge firewalls'
     * own page for edge.*, the Rule components page for a stage's options and
     * the pipeline's order, Settings for the rest.
     */
    private function page(string $key): ?string
    {
        if (! $this->schema->has($key)) {
            return null;
        }

        return match (true) {
            str_starts_with($key, 'edge.') => self::PAGE_EDGE,
            str_starts_with($key, 'pipeline.'), $this->stageOf($key) !== null => self::PAGE_COMPONENTS,
            default => self::PAGE_SETTINGS,
        };
    }

    /**
     * The stage whose option a setting is; null when shieldon.stages is
     * malformed, which the doctor reports.
     */
    private function stageOf(string $key): ?string
    {
        try {
            return $this->catalog->stageOf($key);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The config key and environment variable of a key of config/shieldon.php.
     *
     * @param  array<string, string>  $env
     * @return array{config: string, env: string|null}
     */
    private function source(string $key, array $env): array
    {
        return ['config' => 'shieldon.'.$key, 'env' => $env[$key] ?? null];
    }

    /**
     * A value as the page shows it: a scalar, null, or a list of scalars
     * joined with commas.
     */
    private static function plain(mixed $value): string|int|float|bool|null
    {
        if (is_array($value)) {
            $scalars = array_filter($value, is_scalar(...));

            return count($scalars) === count($value) ? implode(', ', array_map(strval(...), $scalars)) : sprintf('%d entries', count($value));
        }

        return is_scalar($value) || $value === null ? $value : get_debug_type($value);
    }

    private static function kind(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'bool',
            is_int($value), is_float($value) => 'number',
            default => 'text',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(
        string $id,
        mixed $value,
        string $kind = 'text',
        ?string $config = null,
        ?string $env = null,
        ?string $page = null,
        bool $stored = false,
        ?string $command = null,
    ): array {
        return [
            'id' => $id,
            'value' => $value,
            'kind' => $kind,
            'config' => $config,
            'env' => $env,
            'page' => $page,
            'stored' => $stored,
            'command' => $command,
        ];
    }

    /**
     * The second line behind the rows, which never carry a secret: a
     * row's value is replaced when it is a secret as a whole. The free
     * text, each health check's detail, was redacted by the doctor as it
     * ran, and only where it quotes something from outside (an exception
     * or a provider's error may quote a credential). The structure (ids,
     * kinds, config keys, variables, pages, commands) and the doctor's
     * own words are left alone, so a password that is an ordinary word
     * ("secret", "shieldon") breaks neither the page nor gives itself
     * away by where it was replaced.
     *
     * @param  array<string, mixed>  $report
     * @param  list<string>  $secrets
     * @return array<string, mixed>
     */
    private function scrub(array $report, array $secrets): array
    {
        foreach (['install', 'features', 'variables'] as $section) {
            foreach ($report[$section] as $i => $row) {
                if (is_string($row['value']) && in_array($row['value'], $secrets, true)) {
                    $report[$section][$i]['value'] = self::HIDDEN;
                }
            }
        }

        return $report;
    }

    /**
     * The secret values of the configuration: those of config/shieldon.php
     * (by key), the credentials stored from the panel (opened, held only
     * here), APP_KEY and the previous keys, and the passwords and URLs of
     * the database, Redis and cache connections. Longest first, and none
     * shorter than 4 characters, which would hide ordinary words.
     *
     * @return list<string>
     */
    private function secretValues(?Settings $settings): array
    {
        $values = [];
        $collect = function (array $section, string $prefix) use (&$values, &$collect): void {
            foreach ($section as $key => $value) {
                $path = $prefix.$key;

                if (is_array($value)) {
                    $collect($value, $path.'.');
                } elseif (is_string($value) && $this->secret($path, $value)) {
                    $values[] = $value;
                }
            }
        };

        $shieldon = $this->config->get('shieldon');
        $collect(is_array($shieldon) ? $shieldon : [], '');

        $more = [$this->config->get('app.key'), ...(array) $this->config->get('app.previous_keys', [])];

        foreach (['database.connections', 'database.redis', 'cache.stores'] as $section) {
            $connections = $this->config->get($section);

            foreach (is_array($connections) ? $connections : [] as $connection) {
                if (is_array($connection)) {
                    $more[] = $connection['password'] ?? null;
                    $more[] = $connection['url'] ?? null;
                }
            }
        }

        foreach ($more as $value) {
            if (is_string($value)) {
                $values[] = $value;
            }
        }

        $values = [...$values, ...$this->storedSecrets($settings)];
        $values = array_values(array_unique(array_filter($values, static fn (string $value): bool => strlen($value) >= 4)));
        usort($values, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $values;
    }

    /**
     * The credentials stored from the panel (SettingType::Secret, sealed
     * in the database), opened. One that cannot be opened is left out:
     * the health checks report it, and its sealed form quotes nothing.
     *
     * @return list<string>
     */
    private function storedSecrets(?Settings $settings): array
    {
        if ($settings === null) {
            return [];
        }

        $values = [];

        foreach ($this->schema->all() as $key => $setting) {
            if ($setting->type !== SettingType::Secret || ! $settings->isStored($key)) {
                continue;
            }

            try {
                $secret = $settings->secret($key, $this->app->make(SecretBox::class))?->reveal();
            } catch (Throwable) {
                continue;
            }

            if ($secret !== null) {
                $values[] = $secret;
            }
        }

        return $values;
    }
}
