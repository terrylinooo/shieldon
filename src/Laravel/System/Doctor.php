<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Schema\Builder;
use Illuminate\Foundation\Http\Kernel as FoundationHttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use ReflectionProperty;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Http\ProxyRanges;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\OrderJudge;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\ProbePattern;
use Shieldon\Core\Queries\Dashboard;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ClosedGate;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Shieldon\Laravel\Honeypot\TrapRoutes;
use Shieldon\Laravel\Http\Middleware\CatchProbes;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Laravel\Http\Panel\PanelAssets;
use Shieldon\Laravel\Http\Panel\PanelLogo;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Inspection\PipelineCatalog;
use Shieldon\Laravel\Inspection\PipelineChanges;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Notifications\AlertRoutes;
use Shieldon\Laravel\Notifications\FirewallAlert;
use Shieldon\Laravel\Probes\RouterPaths;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Storage\CacheCounterStore;
use Shieldon\Laravel\Storage\ComponentStore;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * The checks of shieldon:doctor, in one place for the command and the
 * panel's System page: what the firewall needs before it meets a
 * visitor (the tables, the settings, the stages, the counter store, the
 * CAPTCHA driver), what alerts and the edge firewalls need, and the
 * panel itself. Each of them, broken, fails requests or the first
 * challenge instead.
 *
 * Only run(network: true) makes network calls: it asks each edge
 * firewall for its list. No line ever holds a credential; checks name
 * keys, never values.
 */
final readonly class Doctor
{
    /**
     * The columns each table must have, as the migration creates them.
     */
    private const COLUMNS = [
        'rules' => ['ip', 'type', 'reason', 'created_at', 'expires_at', 'attempts', 'last_attempt_at'],
        'logs' => ['id', 'ip', 'action', 'reason', 'detail', 'method', 'path', 'user_agent', 'occurred_at'],
        'settings' => ['name', 'value'],
        'components' => ['id', 'name', 'description', 'match', 'action', 'conditions', 'created_at', 'updated_at'],
    ];

    /**
     * Days after which the edge ranges in use are called old.
     */
    public const RANGES_MAX_AGE_DAYS = 90;

    private const SEVERAL_SERVERS = 'docs/3.x/several-servers.md';

    public function __construct(private Container $app, private Config $config) {}

    /**
     * @param  bool  $network  Also ask each edge firewall for its list (network calls).
     * @param  (Closure(string): string)|null  $redact  Applied to the text that comes from outside
     *                                                  (exception messages, providers' errors), never to the doctor's own.
     */
    public function run(bool $network = false, ?Closure $redact = null): HealthReport
    {
        $out = new HealthReport($redact);
        $app = $this->app;
        $config = $this->config;

        $tables = $this->checkTables($out, $app, $config);
        // The settings in force are read from the settings table; what
        // needs them cannot be checked without it.
        $skip = ($tables['settings'] ?? false) ? null : 'needs the settings table';

        $out->check('Settings (config/shieldon.php and stored settings)', function () use ($app): string {
            $app->make(SettingsLoader::class)->load();

            return 'valid';
        }, $skip);

        $this->checkStoredSecrets($out, $app, $skip);

        // Built as a request builds it: the components are read only when
        // one is switched on, so a missing components table fails this
        // only then.
        $out->check('Inspection stages', function () use ($app): string {
            $app->make(InspectionPipeline::class);
            $layout = $app->make(PipelineLayout::class);

            return sprintf('%d of %d on, built', count($layout->enabled()), count($layout->entries));
        }, $skip);

        $broken = $this->checkComponents($out, $app, $config, $skip ?? (($tables['components'] ?? false) ? null : 'needs the components table'));
        $this->checkPipeline($out, $app, $skip, ($tables['components'] ?? false) ? $broken : null);
        $this->checkHoneypot($out, $app, $config);
        $this->checkProbes($out, $app, $config);

        $this->checkCounters($out, $app, $config);
        $this->checkCaptcha($out, $app, $config, $skip);
        try {
            $edge = $app->make(EdgeSetup::class);
            $edgeEnabled = $edge->enabled();
            $edgeQueue = $edgeEnabled && $edge->syncOnChange();
        } catch (Throwable) {
            // checkEdge() reports the malformed section.
            $edgeEnabled = $edgeQueue = false;
        }

        $this->checkSharedState($out, $config, $edgeEnabled);
        $this->checkQueue($out, $config, $edgeQueue);
        $this->checkAlerts($out, $app, $config);
        $this->checkEdge($out, $app, $network);
        $this->checkTrustedProxies($out, $app, $config);
        $this->checkPanel($out, $app, $config);

        return $out;
    }

    /**
     * @return array<string, bool> Whether each table (rules, logs, settings) works.
     */
    private function checkTables(HealthReport $out, Container $app, Config $config): array
    {
        $ok = [];

        try {
            $database = DatabaseOptions::from($config);
        } catch (Throwable $e) {
            $out->add('Database configuration', HealthStatus::Fail, $out->says($e));

            return [];
        }

        try {
            $failsClosed = $app->make(PipelineLayout::class)->isEnabled(BuiltinStages::RULE_LIST);
        } catch (Throwable) {
            // The layout needs the settings and the components; without
            // them, go by the configuration.
            $failsClosed = in_array(RuleListRule::class, (array) $config->get('shieldon.stages', []), true);
        }

        try {
            $componentsOn = $app->make(PipelineCatalog::class)->componentsOn($app->make(Settings::class)) !== [];
        } catch (Throwable) {
            // Without the settings, the settings table's check says why.
            $componentsOn = false;
        }

        foreach (array_keys(self::COLUMNS) as $key) {
            $table = $database->table($key);

            if ($key === 'components' && ! $componentsOn) {
                // No component is switched on, so no request reads this
                // table: a missing one is a warning, not a failure.
                $ok[$key] = $this->checkComponentsTable($out, $app, $database, $table);

                continue;
            }

            $ok[$key] = $out->check(sprintf('Table %s (%s)', $table, $key), function () use ($app, $database, $key, $table): string {
                $repository = match ($key) {
                    'rules' => $app->make(RuleRepository::class),
                    'logs' => $app->make(LogRepository::class),
                    'settings' => $app->make(SettingsRepository::class),
                    'components' => $app->make(ComponentRepository::class),
                };
                $eloquent = $repository instanceof EloquentRuleRepository
                    || $repository instanceof EloquentLogRepository
                    || $repository instanceof EloquentSettingsRepository
                    || $repository instanceof ComponentStore;

                if ($eloquent) {
                    $this->assertMigrated($app->make(ConnectionResolverInterface::class)->connection($database->connection)->getSchemaBuilder(), $key, $table);
                }

                // Read through the repository, as the firewall does.
                match (true) {
                    $repository instanceof RuleRepository => $repository->count(),
                    $repository instanceof LogRepository => $repository->count(new LogQuery(limit: 1)),
                    $repository instanceof ComponentRepository => $repository->survey(),
                    default => $repository->all(),
                };

                return $eloquent ? 'ready' : sprintf('custom %s, readable', get_debug_type($repository));
            });

            if (! $ok[$key] && $key === 'rules' && $failsClosed) {
                $out->add('', HealthStatus::Fail, 'RuleListRule is in shieldon.stages, so every request fails with a database error until this is fixed');
            }

            if (! $ok[$key] && $key === 'components') {
                $out->add('', HealthStatus::Fail, 'a component built in the panel is switched on, so every request through the shieldon middleware reads this table and fails until this is fixed');
            }

            if (! $ok[$key] && $key === 'settings') {
                $out->add('', HealthStatus::Fail, 'the firewall reads its settings from this table, so every request through the shieldon middleware fails until this is fixed, whatever the stages');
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
            throw new HealthFailure('missing: run "php artisan migrate"');
        }

        $missing = [];

        foreach (self::COLUMNS[$key] as $column) {
            if (! $schema->hasColumn($table, $column)) {
                $missing[] = $column;
            }
        }

        if ($missing !== []) {
            throw new HealthFailure(sprintf('not migrated: columns %s are missing', implode(', ', $missing)));
        }
    }

    /**
     * The components table when no component is switched on: a problem
     * is a warning, since no request reads the table until one is.
     */
    private function checkComponentsTable(HealthReport $out, Container $app, DatabaseOptions $database, string $table): bool
    {
        $label = sprintf('Table %s (components)', $table);

        try {
            $repository = $app->make(ComponentRepository::class);

            if ($repository instanceof ComponentStore) {
                $this->assertMigrated($app->make(ConnectionResolverInterface::class)->connection($database->connection)->getSchemaBuilder(), 'components', $table);
            }

            $repository->survey();
            $out->add($label, HealthStatus::Ok, $repository instanceof ComponentStore ? 'ready' : sprintf('custom %s, readable', get_debug_type($repository)));

            return true;
        } catch (Throwable $e) {
            $out->add($label, HealthStatus::Warn, $out->says($e).'; no component is switched on, so requests do not read this table yet, but the Rule components page cannot build one until it works');

            return false;
        }
    }

    /**
     * Every stored component, checked as the firewall would build it: a
     * row edited by hand that does not fit fails when the component is
     * switched on (every request fails), and warns otherwise.
     *
     * @return array<int, string> Why each component that does not fit is left out, by id.
     */
    private function checkComponents(HealthReport $out, Container $app, Config $config, ?string $skip): array
    {
        $broken = [];
        $on = [];
        $stored = 0;

        $out->check('Components built in the panel', function () use ($app, &$broken, &$on, &$stored): string {
            [$components, $broken] = $app->make(ComponentRepository::class)->survey();
            $stored = count($components) + count($broken);
            $on = array_flip($app->make(PipelineCatalog::class)->componentsOn($app->make(Settings::class)));
            $running = count(array_filter($components, static fn (Component $component): bool => isset($on[(int) $component->id])));

            return sprintf('%d stored, %d switched on', count($components) + count($broken), $running + count(array_intersect_key($broken, $on)));
        }, $skip);

        foreach ($broken as $id => $message) {
            $out->add('', isset($on[$id]) ? HealthStatus::Fail : HealthStatus::Warn, sprintf(
                isset($on[$id])
                    ? '%s; it is switched on, so every request through the shieldon middleware fails until it is deleted on the Rule components page'
                    : '%s; it is switched off, so it does not run: delete it on the Rule components page',
                $out->quote($message),
            ));
        }

        if ($stored > 0) {
            $this->noteChangeLock($out, $config);
        }

        return $broken;
    }

    /**
     * Whether the lock every change to the pipeline and the components
     * takes (PipelineChanges) holds across requests and servers: it is in
     * the settings cache store, so a store without locks, or a "null" or
     * "array" one, locks nothing between two requests, and a "file" or
     * "apc" one locks on one server only.
     */
    private function noteChangeLock(HealthReport $out, Config $config): void
    {
        [$store, $driver] = self::cacheDriver($config, Options::from($config, 'settings')->nullableString('cache_store'));

        match ($driver) {
            'null', 'array' => $out->add('', HealthStatus::Warn, sprintf(
                'changes on the Rule components page lock in "%s", whose %s driver holds no lock from one request to the next: two people saving at once may store what neither check allowed. Use a store every server shares (%s)',
                $store,
                $driver,
                self::SEVERAL_SERVERS,
            )),
            'file', 'apc' => $out->add('', HealthStatus::Ok, sprintf(
                'note: changes on the Rule components page lock in "%s", whose %s driver locks on one server only. Fine on a single server (%s)',
                $store,
                $driver,
                self::SEVERAL_SERVERS,
            )),
            default => null,
        };
    }

    /**
     * The order and switches stored from the Rule components page: which
     * stages they switch against shieldon.stages, stages they name that
     * are gone, and what the order judge finds now (the configuration may
     * have changed under them).
     *
     * @param  array<int, string>|null  $broken  The components that do not fit, or null when the components cannot be read.
     */
    private function checkPipeline(HealthReport $out, Container $app, ?string $skip, ?array $broken): void
    {
        $layout = null;

        $out->check('Inspection pipeline order', function () use ($app, $broken, &$layout): string {
            // Every component that fits, so one the stored order names is not taken for a stage that is gone.
            $components = $broken === null ? [] : $app->make(ComponentRepository::class)->survey()[0];
            $layout = $app->make(PipelineCatalog::class)->layout($app->make(Settings::class), $components);

            return $layout->moved()
                ? 'the order was saved on the Rule components page; it differs from shieldon.stages'
                : 'the order is the one shieldon.stages gives';
        }, $skip);

        if (! $layout instanceof PipelineLayout) {
            return;
        }

        $overrides = $layout->overrides();

        foreach (['enabled' => 'switched on', 'disabled' => 'switched off'] as $key => $what) {
            if ($overrides[$key] !== []) {
                $out->add('', HealthStatus::Ok, sprintf(
                    '%s against shieldon.stages on the Rule components page: %s (shieldon:pipeline --reset puts them back)',
                    $what,
                    implode(', ', $overrides[$key]),
                ));
            }
        }

        // Without the components table, every component is unknown, not gone.
        $gone = $broken === null
            ? array_values(array_filter($layout->unknown, static fn (string $id): bool => ! str_starts_with($id, Component::ID_PREFIX)))
            : array_values(array_diff($layout->unknown, array_map(static fn (int $id): string => Component::ID_PREFIX.$id, array_keys($broken))));

        if ($gone !== []) {
            $out->add('', HealthStatus::Warn, sprintf(
                'the stored order or switches name stages that are gone (%s): they are left out; save the order on the Rule components page to forget them',
                implode(', ', $gone),
            ));
        }

        $settings = $app->make(Settings::class);
        $findings = (new OrderJudge)->judge($layout, PipelineChanges::temporaryBans($settings));

        foreach ($findings as $finding) {
            $out->add('', $finding->isError() ? HealthStatus::Warn : HealthStatus::Ok, sprintf(
                '%s: %s%s',
                $finding->isError() ? 'order problem' : 'order note',
                $finding->problem->value,
                $finding->stage === null ? '' : ' ('.$finding->stage.($finding->other === null ? '' : ', '.$finding->other).')',
            ));
        }
    }

    /**
     * What a switched-off honeypot means: nothing, unless a trap file is
     * there, whose decoys the build puts in the front end while no request
     * to them is banned. A config/shieldon.php published before the stage
     * existed lacks it in shieldon.stages.
     *
     * @return array{string, HealthStatus, string}
     */
    private function honeypotOff(Container $app, Config $config): array
    {
        try {
            $traps = $app->make(TrapFile::class)->load();
        } catch (Throwable) {
            $traps = null;
        }

        if ($traps === null || $traps->traps === []) {
            return ['Honeypot', HealthStatus::Ok, 'switched off'];
        }

        $listed = in_array(HoneypotRule::class, (array) $config->get('shieldon.stages', []), true);

        return ['Honeypot', HealthStatus::Warn, sprintf(
            'switched off, yet %s holds %d traps: requests to them get a 404 and no one is banned. %s',
            $app->make(TrapFile::class)->path,
            count($traps->traps),
            $listed
                ? 'Switch it on on the Rule components page, or delete the file and rebuild the front end.'
                : sprintf('Add %s to shieldon.stages (a config/shieldon.php published before it existed lacks it), or delete the file and rebuild the front end.', HoneypotRule::class),
        )];
    }

    /**
     * The honeypot's trap file, when the stage is on: without a valid
     * one the stage does nothing, and a trap that a route of the app
     * answers bans the visitors of that page.
     */
    private function checkHoneypot(HealthReport $out, Container $app, Config $config): void
    {
        try {
            $on = $app->make(PipelineLayout::class)->isEnabled(BuiltinStages::HONEYPOT);
        } catch (Throwable) {
            // Without the settings, go by the configuration; the settings check says why.
            $on = in_array(HoneypotRule::class, (array) $config->get('shieldon.stages', []), true);
        }

        if (! $on) {
            $out->add(...$this->honeypotOff($app, $config));

            return;
        }

        try {
            $file = $app->make(TrapFile::class);
        } catch (Throwable $e) {
            $out->add('Honeypot', HealthStatus::Warn, rtrim($out->says($e), '.').'; the honeypot does nothing until it is set');

            return;
        }

        $traps = $file->load();

        if ($traps === null) {
            $problem = $file->problem();

            // Not set up is a choice, not a fault: the stage waits for the file.
            if ($problem === 'missing') {
                $out->add('Honeypot', HealthStatus::Ok, sprintf('not set up (no %s): run "php artisan shieldon:honeypot generate" to use it', $file->path));
            } else {
                $out->add('Honeypot', HealthStatus::Warn, sprintf('%s cannot be used, so the honeypot does nothing: %s', $file->path, $out->quote((string) $problem)));
            }

            return;
        }

        $routes = $app->make(TrapRoutes::class);
        $cached = $app instanceof CachesRoutes && $app->routesAreCached();
        $out->add('Honeypot', HealthStatus::Ok, sprintf('%d traps in %s, generated %s', count($traps->traps), $file->path, $traps->generatedAt->format('Y-m-d')));

        if (! $cached && $app instanceof Application && $app->environment('production') === true) {
            $out->add('', HealthStatus::Warn, sprintf('the routes are not cached, so every request reads the trap file and registers its %d routes: run "php artisan route:cache" when you deploy', count($traps->traps)));
        }

        foreach ($traps->traps as $trap) {
            $by = $routes->taken($trap->path);

            if ($by !== []) {
                $out->add('', HealthStatus::Fail, sprintf(
                    'the trap %s is answered by %s, so its visitors are banned: run "php artisan shieldon:honeypot generate --force", then rebuild the front end',
                    $trap->path,
                    implode(', ', $by),
                ));
            }
        }

        if ($cached && ! TrapRoutes::sameTraps($routes->registered(), $traps)) {
            $out->add('', HealthStatus::Warn, 'the cached routes hold other traps than the file, so the new traps reach the firewall only where its middleware runs on every request: run "php artisan route:cache" again');
        }
    }

    /**
     * The scanner probes, when the stage is on: whether the catalogue
     * compiles, a group switched on that it lacks, whether a probe no
     * route answers can reach the stage at all, and the app's routes that
     * answer a path a pattern lists (the route wins; listing the path in
     * probes.exceptions says it is meant, and quiets this).
     */
    private function checkProbes(HealthReport $out, Container $app, Config $config): void
    {
        try {
            $on = $app->make(PipelineLayout::class)->isEnabled(BuiltinStages::PROBES);
        } catch (Throwable) {
            $on = in_array(ProbeRule::class, (array) $config->get('shieldon.stages', []), true);
        }

        if (! $on) {
            $out->add('Scanner probes', HealthStatus::Ok, in_array(ProbeRule::class, (array) $config->get('shieldon.stages', []), true)
                ? 'switched off'
                : sprintf('switched off: not in shieldon.stages, as in a config/shieldon.php published before it existed. Add %s after the honeypot, or switch it on on the Rule components page', ProbeRule::class));

            return;
        }

        try {
            $settings = $app->make(Settings::class);
            $factory = new StageFactory($settings);
            $catalogue = $factory->probeCatalogue();
            $groups = $factory->probeGroups();
            $off = $factory->offProbeGroups();
            $options = Options::of($settings, 'probes');
            // Its ban settings too, which the request builds it with.
            $factory->probeRule($catalogue, $app->make(AppRoutes::class), false);
        } catch (Throwable $e) {
            $out->add('Scanner probes', HealthStatus::Fail, rtrim($out->says($e), '.').'; every request it inspects fails until it is fixed');

            return;
        }

        $enabled = array_diff_key($groups, array_flip($off));
        $out->add('Scanner probes', HealthStatus::Ok, sprintf(
            '%d patterns: %d of %d groups on, %d of your own; %d exceptions',
            $catalogue->count(),
            count($enabled),
            count($groups),
            count($options->strings('patterns')),
            count($options->strings('exceptions')),
        ));

        if (($reach = self::probesUnreachable($app, $config)) !== null) {
            $out->add('', HealthStatus::Warn, $reach);
        }

        $answered = $this->answeredProbes($app, $config, $catalogue, [ProbeCatalogue::CUSTOM => $options->strings('patterns'), ...$enabled]);

        if ($answered !== []) {
            $out->add('', HealthStatus::Warn, sprintf(
                'your routes answer paths the probes list, so those paths are never taken for probes: %s. If the route is meant, add the path to probes.exceptions; if not, check what it serves',
                implode('; ', $answered),
            ));
        }
    }

    /**
     * Why a probe no route answers cannot reach the stage, or null when
     * it can: the shieldon middleware runs on every request, or
     * CatchProbes does.
     */
    private static function probesUnreachable(Container $app, Config $config): ?string
    {
        $kernel = null;

        try {
            $kernel = $app->make(HttpKernel::class);
        } catch (Throwable) {
            // No HTTP kernel (a console-only app): no request to reach.
        }

        try {
            $global = $kernel instanceof FoundationHttpKernel ? $kernel->getGlobalMiddleware() : null;
        } catch (Throwable) {
            // Laravel's internals changed: the doctor cannot tell.
            $global = null;
        }

        if ($global === null) {
            return null;
        }

        if (in_array(FirewallMiddleware::class, $global, true) || in_array(CatchProbes::class, $global, true)) {
            return null;
        }

        return Options::from($config, 'probes')->bool('catch_unrouted', true)
            ? sprintf('%s is not in the global middleware, so the stage sees only the requests of the routes behind the shieldon middleware, and not the probes no route answers (most of them): something removed it after the provider added it', CatchProbes::class)
            : 'shieldon.probes.catch_unrouted is off, and the shieldon middleware does not run on every request, so the stage sees only the requests of the routes behind it, and not the probes no route answers (most of them): turn catch_unrouted on';
    }

    /**
     * The paths without "*" of $groups that a route of the app answers,
     * with the route and the group, unless an exception covers them.
     *
     * @param  array<string, list<string>>  $groups
     * @return list<string>
     */
    private function answeredProbes(Container $app, Config $config, ProbeCatalogue $catalogue, array $groups): array
    {
        $routes = $app->make(AppRoutes::class);
        $url = (string) $config->get('app.url', 'http://localhost');
        $host = parse_url($url, PHP_URL_HOST);
        $host = is_string($host) ? $host : 'localhost';
        $scheme = parse_url($url, PHP_URL_SCHEME) === 'https' ? 'https' : 'http';
        $answered = [];

        foreach ($groups as $group => $patterns) {
            foreach ($patterns as $written) {
                $pattern = ProbePattern::parse($written);

                $path = '/'.implode('/', $pattern->segments);

                // A star has no one path to ask the routes about.
                if (str_contains($path, '*')) {
                    continue;
                }

                $visitor = new Visitor('192.0.2.1', headers: ['host' => $host], path: $path, host: $host, scheme: $scheme);
                $route = $catalogue->isProbe($path) ? $routes->answering($visitor) : null;
                $found = $route !== null && $routes instanceof RouterPaths ? $routes->routeOf($visitor) : null;

                // A route that looks the path up ("/{slug}", "storage/{path}")
                // takes any such path; whether it serves this one shows on a
                // request, a 404 making it a probe.
                if ($route !== null && ($found === null || RouterPaths::kindOf($found) === RouterPaths::ROUTE)) {
                    $answered[] = sprintf('%s (%s) by %s', $path, $group, $route);
                }
            }
        }

        return $answered;
    }

    /**
     * Whether the app trusts every proxy, so the client address is
     * whatever X-Forwarded-For says: TrustProxies::at('*') (or '**'), as
     * ->withMiddleware(fn ($m) => $m->trustProxies(at: '*')) sets it, or
     * a TrustProxies subclass in the global middleware with $proxies '*'
     * (the Laravel 10 skeleton). A list of addresses is not every proxy.
     * The HTTP kernel is resolved first: the application's middleware is
     * configured when it is, which an Artisan command never does on its
     * own. Null when it cannot tell: these are Laravel's internals, read by
     * reflection, and a change to them must not break the doctor.
     */
    private static function trustsEveryProxy(Container $app): ?bool
    {
        try {
            $kernel = null;

            try {
                $kernel = $app->make(HttpKernel::class);
            } catch (Throwable) {
                // No HTTP kernel (a console-only app): only the static setting tells.
            }

            $proxies = [(new ReflectionProperty(TrustProxies::class, 'alwaysTrustProxies'))->getValue()];

            foreach ($kernel instanceof FoundationHttpKernel ? $kernel->getGlobalMiddleware() : [] as $middleware) {
                if (is_subclass_of($middleware, TrustProxies::class)) {
                    $proxies[] = (new ReflectionProperty($middleware, 'proxies'))->getDefaultValue();
                }
            }
        } catch (Throwable) {
            return null;
        }

        // Only a lone '*' or '**' trusts everyone; an array lists addresses.
        foreach ($proxies as $value) {
            if (is_string($value) && in_array(trim($value), ['*', '**'], true)) {
                return true;
            }
        }

        return false;
    }

    private function checkCounters(HealthReport $out, Container $app, Config $config): void
    {
        // Resolved once, inside the check: a cache store that is not
        // defined fails here, and the rest of the checks still run.
        $counters = null;

        $out->check('Counter store', function () use ($app, &$counters): string {
            $counters = $app->make(CounterStore::class);
            $key = 'shieldon:doctor:'.bin2hex(random_bytes(8));
            $value = $counters->increment($key, 60);
            $counters->forget($key);

            if ($value !== 1) {
                throw new HealthFailure(sprintf('a new counter started at %d instead of 1', $value));
            }

            return get_debug_type($counters);
        });

        if ($counters instanceof CacheCounterStore) {
            [$store, $driver] = self::cacheDriver($config, Options::from($config, 'counters')->nullableString('cache_store'));

            if ($driver === 'array') {
                $out->add('Counter cache store', HealthStatus::Warn, sprintf(
                    '"%s" uses the array driver, which forgets everything after each request: no filter trips under PHP-FPM, and the scanner probes never ban while probes.ban_after is above 1',
                    $store,
                ));
            }

            if ($driver === 'file') {
                $out->add('Counter cache store', HealthStatus::Warn, sprintf(
                    '"%s" uses the file driver, so each server counts on its own: requests spread over servers slip under the limits. Fine on a single server (%s)',
                    $store,
                    self::SEVERAL_SERVERS,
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
    private function checkSharedState(HealthReport $out, Config $config, bool $edge): void
    {
        $settings = Options::from($config, 'settings');
        [$store, $driver] = self::cacheDriver($config, $settings->nullableString('cache_store'));

        // The array store caches nothing, so every request reads the table.
        if ($driver === 'file' && $settings->int('cache_ttl', 3600) > 0) {
            $out->add('Settings cache store', HealthStatus::Warn, sprintf(
                '"%s" uses the file driver: a change in the panel reaches the other servers only when their cache expires. Fine on a single server (%s)',
                $store,
                self::SEVERAL_SERVERS,
            ));
        }

        if ($edge) {
            [$store, $driver] = self::cacheDriver($config, Options::from($config, 'edge')->nullableString('lock_store'));

            match ($driver) {
                'array' => $out->add('Edge sync lock store', HealthStatus::Warn, sprintf(
                    '"%s" uses the array driver, which locks within one process only: the command and the queued job may sync at once (%s)',
                    $store,
                    self::SEVERAL_SERVERS,
                )),
                'file' => $out->add('Edge sync lock store', HealthStatus::Warn, sprintf(
                    '"%s" uses the file driver, which locks on one server only: two servers may sync at once. Fine on a single server (%s)',
                    $store,
                    self::SEVERAL_SERVERS,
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

    private function checkCaptcha(HealthReport $out, Container $app, Config $config, ?string $skip): void
    {
        $built = $out->check('CAPTCHA driver', function () use ($app): string {
            $manager = $app->make(CaptchaManager::class);
            $driver = $manager->getDefaultDriver();

            // Rendering a form draws the image or checks the keys, as the
            // first challenged visitor would.
            $manager->captcha()->form(new Visitor('127.0.0.1'), new FormOptions('en'));

            return $driver;
        }, $skip);

        if ($built && $app->make(CaptchaManager::class)->getDefaultDriver() === 'slider') {
            $this->checkSlider($out, $app, $config);
        }
    }

    /**
     * What the slider needs beyond its options: a writable directory for
     * its backgrounds' scaled copies, without which every request decodes
     * the full picture again, and views that include its styles, without
     * which the puzzle is not laid out.
     */
    private function checkSlider(HealthReport $out, Container $app, Config $config): void
    {
        $options = $config->get('shieldon.captcha.drivers.slider');
        $options = is_array($options) ? $options : [];
        $cache = array_key_exists('cache_path', $options) ? $options['cache_path'] : CaptchaManager::sliderCachePath();

        if (($options['backgrounds'] ?? []) !== []) {
            $this->checkSliderCache($out, $app, $cache);
        }

        // The styles go into the layout's <head> through a stack; a view
        // published before the slider existed has no place for them.
        $views = [
            'shieldon::layout' => ['/@stack\s*\(\s*[\'"]styles[\'"]/', "@stack('styles') inside its <style> element"],
            'shieldon::challenge' => ['/\$captchaStyles\b/', "@push('styles') block for \$captchaStyles"],
        ];

        foreach ($views as $view => [$pattern, $missing]) {
            try {
                $file = $app->make('view')->getFinder()->find($view);
            } catch (Throwable) {
                continue;
            }

            $contents = @file_get_contents($file);

            if (is_string($contents) && preg_match($pattern, $contents) !== 1) {
                $out->add('Slider styles', HealthStatus::Warn, sprintf(
                    'no %s in the published %s, so the puzzle is shown without its styles: add it as in the package\'s view', $missing, $this->relative($file),
                ));
            }
        }
    }

    /**
     * The directory of the backgrounds' scaled copies, checked as the
     * user the doctor runs as, which need not be the web server's: the
     * lines name that user. The doctor never makes the directory; pages
     * served by the web server do, so on a server set up right it belongs
     * to the web server's user. Run from the console (as a deploy user
     * or root), a directory of another user's is no fault: the line says
     * whose it is and where to check as the web server's user, the
     * panel's System page. Run there, it warns.
     */
    private function checkSliderCache(HealthReport $out, Container $app, mixed $cache): void
    {
        $label = 'Slider background cache';

        if (! is_string($cache)) {
            $out->add($label, HealthStatus::Ok, 'off (cache_path is null): each process decodes the backgrounds once');

            return;
        }

        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        $user = $this->userName($uid);
        $web = "the web server's user must be able to write it";

        if (! is_dir($cache)) {
            $parent = dirname($cache);

            while (! file_exists($parent) && dirname($parent) !== $parent) {
                $parent = dirname($parent);
            }

            is_dir($parent) && is_writable($parent)
                ? $out->add($label, HealthStatus::Ok, sprintf('%s is made by the first page served (%s can write %s; %s too)', $cache, $user, $parent, $web))
                : $out->add($label, HealthStatus::Warn, sprintf('%s is missing and %s cannot write %s to make it, so each request may decode the full backgrounds again: make it, %s, or set shieldon.captcha.drivers.slider.cache_path', $cache, $user, $parent, $web));

            return;
        }

        $owner = @fileowner($cache);
        $writable = is_writable($cache);
        $foreign = $uid !== null && $owner !== false && $owner !== $uid;

        if (($foreign || ! $writable) && $app instanceof Application && $app->runningInConsole()) {
            $out->add($label, HealthStatus::Ok, sprintf(
                '%s belongs to %s, mode %s, checked as %s: whether the web server\'s user can write it shows on the panel\'s System page (GET /system), which runs as that user, or with "sudo -u <web user> php artisan shieldon:doctor"',
                $cache, $owner === false ? 'an unknown user' : $this->userName($owner), substr(sprintf('%o', (int) @fileperms($cache)), -4), $user,
            ));

            return;
        }

        if (! $writable) {
            $out->add($label, HealthStatus::Warn, sprintf('%s cannot be written by %s, so each request may decode the full backgrounds again: %s, or set shieldon.captcha.drivers.slider.cache_path', $cache, $user, $web));

            return;
        }

        if ($foreign) {
            // @codeCoverageIgnoreStart
            $out->add($label, HealthStatus::Warn, sprintf('%s belongs to %s, not %s, who ran this check: %s', $cache, $this->userName($owner), $user, $web));

            return;
            // @codeCoverageIgnoreEnd
        }

        $out->add($label, HealthStatus::Ok, sprintf('%s (writable by %s; %s too)', $cache, $user, $web));
    }

    /**
     * A user's name where posix says it, else its id, else "this user".
     */
    private function userName(?int $uid): string
    {
        if ($uid === null) {
            // @codeCoverageIgnoreStart
            return 'this user';
            // @codeCoverageIgnoreEnd
        }

        $entry = function_exists('posix_getpwuid') ? posix_getpwuid($uid) : false;

        return is_array($entry) ? sprintf('user %s', $entry['name']) : sprintf('user %d', $uid);
    }

    /**
     * A path inside the app as the developer knows it, from its root.
     */
    private function relative(string $file): string
    {
        $base = rtrim(base_path(), '/\\').DIRECTORY_SEPARATOR;

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    private function checkQueue(HealthReport $out, Config $config, bool $edge): void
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
                $out->add($label, HealthStatus::Warn, sprintf('"%s" runs jobs during the request; use a queued connection in production', $connection));

                if ($section === 'notifications') {
                    // No delayed job there: the next ban of the kind sends the summary.
                    $out->add('Alert summaries', HealthStatus::Warn, 'wait for the next ban of their kind');
                }
            } else {
                $out->add($label, HealthStatus::Ok, is_string($connection) ? $connection : 'default');
            }
        }

        $notification = $config->get('shieldon.notifications.notification');

        if ($notification !== null && (! is_string($notification) || ! is_a($notification, FirewallAlert::class, true))) {
            $out->add('Notification class', HealthStatus::Fail, sprintf('shieldon.notifications.notification must be %s or a subclass of it', FirewallAlert::class));
        }

    }

    /**
     * Builds Core's senders from the webhook routes, as an alert would, so
     * a malformed URL, token or chat id shows here and not as a failed
     * job; and the throttle, so a window out of range does too. Nothing is
     * sent: shieldon:alert-test does that. The routes' values are never
     * shown.
     */
    private function checkAlerts(HealthReport $out, Container $app, Config $config): void
    {
        $routes = null;

        $ok = $out->check('Alert routes', function () use ($config, &$routes): string {
            $routes = AlertRoutes::configured(Options::from($config, 'notifications')->section('routes')->all());

            return $routes === [] ? 'none set: no alerts are sent' : implode(', ', array_keys($routes));
        });

        if ($ok && is_array($routes)) {
            $failures = [];
            $channels = $app->make(AlertRoutes::class)->channels($routes, static function (Throwable $e, string $channel) use (&$failures): void {
                $failures[$channel] = $e;
            });

            foreach ($channels->names() as $channel) {
                $out->add(sprintf('Alert route %s', $channel), HealthStatus::Ok, 'valid (php artisan shieldon:alert-test sends a test)');
            }

            foreach ($failures as $channel => $e) {
                $out->add(sprintf('Alert route %s', $channel), HealthStatus::Fail, AlertRoutes::describe($e, $out->quote(...)));
            }
        }

        $out->check('Alert throttle', function () use ($app): string {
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
    private function checkStoredSecrets(HealthReport $out, Container $app, ?string $skip): void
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

        $out->check('Stored credentials', static function () use ($app, $settings, $stored): string {
            $unreadable = [];

            foreach ($stored as $key) {
                try {
                    $settings->secret($key, $app->make(SecretBox::class));
                } catch (UnreadableSecret) {
                    $unreadable[] = $key;
                }
            }

            if ($unreadable !== []) {
                throw new HealthFailure(sprintf(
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
    private function checkEdge(HealthReport $out, Container $app, bool $reach): void
    {
        $setup = $app->make(EdgeSetup::class);
        $drivers = null;

        $ok = $out->check('Edge firewalls', function () use ($setup, &$drivers): string {
            $drivers = $setup->drivers();

            return $drivers === [] ? 'none configured (shieldon.edge.drivers)' : implode(', ', $drivers);
        });

        if (! $ok || $drivers === []) {
            return;
        }

        try {
            [$built, $failed] = $setup->providers();
        } catch (Throwable $e) {
            $out->add('Edge providers', HealthStatus::Fail, $out->says($e));

            return;
        }

        // Shieldon's own words: building a driver makes no request, so no
        // provider's error is among them (EdgeSetup::describe()).
        foreach ($failed as $name => $message) {
            $out->add(sprintf('Edge %s', $name), HealthStatus::Fail, $message);
        }

        foreach ($built as $name => $edge) {
            if (! $reach) {
                $out->add(sprintf('Edge %s', $name), HealthStatus::Ok, sprintf('%s, credentials set (--edge asks it for its list)', $edge->provider()));

                continue;
            }

            $out->check(sprintf('Edge %s', $name), static function () use ($edge, $out): string {
                try {
                    $held = $edge->read()->count();
                } catch (Throwable $e) {
                    throw new HealthFailure(EdgeSetup::describe($e, $out->quote(...)));
                }

                return sprintf('%s answered: %d %s held', $edge->provider(), $held, $held === 1 ? 'entry' : 'entries');
            });
        }

        $out->check('Edge exclusions and cap', function () use ($setup, $out): string {
            try {
                $setup->desired();
            } catch (Throwable $e) {
                throw new HealthFailure(EdgeSetup::describe($e, $out->quote(...)));
            }

            return sprintf('at most %d bans per provider', Options::of($setup->settings(), 'edge')->int('max_entries', 1000));
        });

        if ($setup->dryRun()) {
            $out->add('Edge dry run', HealthStatus::Warn, 'shieldon.edge.dry_run is on: syncs only report what they would change');
        }

        try {
            $syncs = $app->make(EdgeStateRepository::class)->syncs();
        } catch (Throwable) {
            $out->add('Edge sync state', HealthStatus::Warn, 'cannot be read, so the panel shows no sync: run "php artisan migrate"');

            return;
        }

        if ($syncs === []) {
            $out->add('Edge sync state', HealthStatus::Warn, 'no sync yet: run "php artisan shieldon:edge-sync" and schedule it');
        }

        foreach ($syncs as $sync) {
            $out->add(
                sprintf('Edge last sync %s', $sync->name),
                $sync->succeeded() ? HealthStatus::Ok : HealthStatus::Warn,
                sprintf('%s UTC%s', $sync->syncedAt->format('Y-m-d H:i:s'), $sync->error === null ? '' : ': '.$out->quote($sync->error)),
            );
        }
    }

    /**
     * The edge network the client IP is read behind
     * (shieldon.trusted_proxies), and how old its ranges are.
     */
    private function checkTrustedProxies(HealthReport $out, Container $app, Config $config): void
    {
        $everyProxy = self::trustsEveryProxy($app);

        if ($everyProxy === true) {
            $out->add('TrustProxies', HealthStatus::Warn, 'trusts every address ("*"): if the server answers requests that do not come through your proxy, a forged X-Forwarded-For picks the client address, so a client can dodge its bans and get any address banned (temporary bans, escalations, the honeypot); trust only your proxies\' addresses, or answer only through them');
        } elseif ($everyProxy === null) {
            $out->add('TrustProxies', HealthStatus::Ok, 'cannot tell which proxies are trusted: Laravel\'s TrustProxies has changed; check that it does not trust every address');
        }

        $options = Options::from($config, 'trusted_proxies');
        $preset = trim((string) $options->nullableString('preset'));

        if ($preset === '') {
            $out->add('Trusted proxy preset', HealthStatus::Ok, 'none: the client IP is Request::ip() (TrustProxies)');

            return;
        }

        $ranges = null;

        $ok = $out->check('Trusted proxy preset', function () use ($app, $config, $preset, &$ranges): string {
            $store = $app->make(EdgeRangesStore::class);
            VisitorFactory::fromConfig($config, $store);
            $edge = TrustedEdge::fromName($preset);
            $ranges = $store->ranges($edge);

            return sprintf('%s, client IP from %s, %d ranges published %s (%s)', $edge->label(), $edge->header(), count($ranges->ranges), $ranges->updated, $ranges->refreshed ? 'refreshed, shared by every server' : 'shipped with Shieldon');
        });

        if (trim((string) $options->nullableString('ranges_path')) !== '') {
            $out->add('Trusted proxy ranges', HealthStatus::Warn, 'shieldon.trusted_proxies.ranges_path is no longer read: run "php artisan shieldon:edge-ranges", which stores the ranges in the database (UPGRADE.md)');
        }

        if (! $ok || ! $ranges instanceof ProxyRanges) {
            return;
        }

        if ($ranges->problem !== null) {
            $out->add('Trusted proxy ranges', HealthStatus::Warn, $out->quote($ranges->problem));
        }

        $published = DateTimeImmutable::createFromFormat('!Y-m-d', $ranges->updated);
        $now = $app->make(Clock::class)->now();

        if ($ranges->edge !== TrustedEdge::Google && $published !== false && $now->getTimestamp() - $published->getTimestamp() > self::RANGES_MAX_AGE_DAYS * 86400) {
            $out->add('Trusted proxy ranges', HealthStatus::Warn, sprintf('older than %d days: run "php artisan shieldon:edge-ranges" and schedule it weekly', self::RANGES_MAX_AGE_DAYS));
        }
    }

    private function checkPanel(HealthReport $out, Container $app, Config $config): void
    {
        if (! Options::from($config, 'panel')->bool('enabled', true)) {
            $out->add('Admin panel', HealthStatus::Ok, 'turned off');

            return;
        }

        $out->check('Admin panel dashboard', function () use ($config): string {
            $days = Options::from($config, 'panel')->int('dashboard_days', 7);

            if ($days < 1 || $days > Dashboard::MAX_DAYS) {
                throw new HealthFailure(sprintf('shieldon.panel.dashboard_days must be between 1 and %d, %d given', Dashboard::MAX_DAYS, $days));
            }

            return sprintf('counts %d %s', $days, $days === 1 ? 'day' : 'days');
        });

        $this->checkPanelAuth($out, $app, $config);
        $this->checkLogo($out, $app, $config);

        $assets = $app->make(PanelAssets::class);
        $publish = 'run "php artisan vendor:publish --tag=shieldon-assets --force"';

        match (true) {
            ! $assets->isPublished() => $out->add('Admin panel files', HealthStatus::Warn, 'not published: '.$publish),
            $assets->isStale() => $out->add('Admin panel files', HealthStatus::Warn, 'out of date: '.$publish),
            default => $out->add('Admin panel files', HealthStatus::Ok, 'published'),
        };
    }

    /**
     * Who may sign in: Shieldon's accounts need their table and an Owner,
     * and no "auth" of the app in front; gate mode needs the app's
     * viewShieldon gate.
     */
    private function checkPanelAuth(HealthReport $out, Container $app, Config $config): void
    {
        try {
            $mode = PanelAuth::modeOf($config);
        } catch (InvalidConfig $e) {
            $out->add('Admin panel sign-in', HealthStatus::Fail, $out->says($e));

            return;
        }

        if ($mode === PanelAuthMode::Gate) {
            $gate = $app->make(Gate::class);
            $defined = ! ClosedGate::is($gate->abilities()[PanelAuth::ABILITY] ?? ClosedGate::callback());
            $abilities = count(array_filter(array_keys($gate->abilities()), static fn (string $ability): bool => str_starts_with($ability, 'shieldon:')));

            $defined
                ? $out->add('Admin panel sign-in', HealthStatus::Ok, sprintf('gate mode, the app\'s users through viewShieldon%s', $abilities === 0 ? ', every permission' : sprintf(', %d shieldon:* gates', $abilities)))
                : $out->add('Admin panel sign-in', HealthStatus::Fail, 'shieldon.panel.auth is "gate" but the app does not define the viewShieldon gate, so no one can open the panel');

            return;
        }

        try {
            $owner = $app->make(Accounts::class)->hasOwner();
        } catch (Throwable) {
            $out->add('Admin panel sign-in', HealthStatus::Fail, 'the users table cannot be read, so no one can sign in: run "php artisan migrate"');

            return;
        }

        $owner
            ? $out->add('Admin panel sign-in', HealthStatus::Ok, sprintf('Shieldon accounts, sessions end after %d idle minutes', PanelAuth::sessionMinutesOf($config)))
            : $out->add('Admin panel sign-in', HealthStatus::Warn, 'no Owner yet, so no one can sign in: run "php artisan shieldon:admin create"');

        // An app's "auth" in front of Shieldon's own login page sends
        // everyone to the app's login first (the old advice for gate mode).
        $auth = array_filter(Options::from($config, 'panel')->strings('middleware'), static fn (string $name): bool => $name === 'auth' || str_starts_with($name, 'auth:'));

        if ($auth !== []) {
            $out->add('Admin panel middleware', HealthStatus::Warn, sprintf('"%s" is in shieldon.panel.middleware, so the app\'s login comes before the panel\'s own: remove it, or set shieldon.panel.auth to "gate" to use the app\'s users', implode('", "', $auth)));
        }
    }

    /**
     * The panel's logo. Neither problem stops the firewall or the panel,
     * which shows Shieldon's logo instead, so both are warnings.
     */
    private function checkLogo(HealthReport $out, Container $app, Config $config): void
    {
        try {
            $stored = $app->make(LogoStore::class)->get() !== null;
        } catch (Throwable) {
            $out->add('Admin panel logo', HealthStatus::Warn, 'the files table cannot be read, so a logo cannot be uploaded: run "php artisan migrate"');

            return;
        }

        $out->check('Admin panel logo', function () use ($out, $app, $config, $stored): string {
            $url = $app->make(PanelLogo::class)->configured();

            if ($url === null && trim((string) Options::from($config, 'panel')->nullableString('logo')) !== '') {
                $out->add('Admin panel logo', HealthStatus::Warn, 'shieldon.panel.logo must be an http(s) URL or a path under public/; it is ignored');
            }

            return match (true) {
                $stored => 'uploaded on the Settings screen',
                $url !== null => 'shieldon.panel.logo',
                default => 'Shieldon\'s own',
            };
        });
    }
}
