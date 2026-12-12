<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Enums\StorageStatus;
use Shieldon\Laravel\Notifications\AlertRoutes;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\System\ConfigVariables;
use Shieldon\Laravel\System\Doctor;
use Shieldon\Laravel\System\HealthFailure;
use Shieldon\Laravel\System\HealthReport;
use Shieldon\Laravel\System\SystemReport;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_765_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    $this->cloudflare = new FakeCloudflare;
    $this->cloudflare->pendingPolls = 0;
    app()->instance(EdgeHttp::class, $this->cloudflare);
});

afterEach(function () {
    Carbon::setTestNow();
});

function systemSignIn(object $test, string $username, Role $role, ?Permissions $permissions = null): void
{
    $test->accounts->create($username, '', 'correct horse battery', $role, $permissions);
    $test->postJson('/shieldon/api/auth/login', ['username' => $username, 'password' => 'correct horse battery'])->assertOk();
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function systemRow(array $rows, string $id): array
{
    foreach ($rows as $row) {
        if ($row['id'] === $id) {
            return $row;
        }
    }

    throw new RuntimeException('no row '.$id);
}

/**
 * Pretends the configuration ("config") or the routes ("routes") are
 * cached, as config:cache and route:cache leave a file behind, for the
 * length of $run.
 */
function whileCached(string $what, Closure $run): mixed
{
    [$path, $flag] = $what === 'config'
        ? [app()->getCachedConfigPath(), 'config_loaded_from_cache']
        : [app()->getCachedRoutesPath(), 'routes.cached'];
    $had = app()->bound($flag) ? app($flag) : null;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, '<?php return [];');
    app()->instance($flag, true);

    try {
        return $run();
    } finally {
        @unlink($path);
        $had === null ? app()->offsetUnset($flag) : app()->instance($flag, $had);
    }
}

describe('the System page', function () {
    it('says how much of the pipeline is on, stored from the Rule components page, and sends a stage\'s option there', function () {
        systemSignIn($this, 'ops', Role::Admin);
        app(SettingsRepository::class)->put([
            'pipeline.enabled' => ['rdns', 'cookie'],
            'pipeline.disabled' => ['header'],
        ]);

        $response = $this->getJson('/shieldon/api/system')->assertOk();

        expect(systemRow($response->json('features'), 'pipeline'))->toMatchArray(['value' => '7 of 11', 'page' => 'components', 'stored' => true])
            ->and(systemRow($response->json('features'), 'pipeline_overrides'))->toMatchArray([
                'value' => 'on: rdns, cookie; off: header',
                'page' => 'components',
                'stored' => true,
                'command' => 'php artisan shieldon:pipeline --reset',
            ]);
    });

    it('leaves the pipeline\'s count out while its stages cannot be read', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('shieldon.stages', 'not a list');

        expect(systemRow($this->getJson('/shieldon/api/system')->assertOk()->json('features'), 'pipeline')['value'])->toBeNull();
    });

    it('shows the versions, the environment, the panel and what is cached', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('app.env', 'staging');
        config()->set('app.debug', true);

        $response = $this->getJson('/shieldon/api/system')->assertOk();
        $install = $response->json('install');

        expect(systemRow($install, 'shieldon')['value'])->toBe('3.0.0')
            ->and(systemRow($install, 'php')['value'])->toBe(PHP_VERSION)
            ->and(systemRow($install, 'laravel')['value'])->toBe(app()->version())
            ->and(systemRow($install, 'environment'))->toMatchArray(['value' => 'staging', 'env' => 'APP_ENV', 'config' => 'app.env'])
            ->and(systemRow($install, 'debug'))->toMatchArray(['value' => true, 'kind' => 'bool', 'env' => 'APP_DEBUG'])
            ->and(systemRow($install, 'app_key'))->toMatchArray(['value' => true, 'kind' => 'secret'])
            ->and(systemRow($install, 'panel_path'))->toMatchArray(['value' => '/shieldon', 'env' => 'SHIELDON_PANEL_PATH', 'config' => 'shieldon.panel.path'])
            ->and(systemRow($install, 'auth_mode'))->toMatchArray(['value' => 'shieldon', 'kind' => 'status', 'env' => 'SHIELDON_PANEL_AUTH'])
            ->and(systemRow($install, 'config_cached'))->toMatchArray(['value' => false, 'command' => null])
            ->and(systemRow($install, 'routes_cached'))->toMatchArray(['value' => false, 'command' => null])
            ->and($response->json('config_file'))->toBe('vendor/shieldon/shieldon/config/shieldon.php');
    });

    it('shows each switch with the variable that sets it, read from config/shieldon.php', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('shieldon.mcp.enabled', false);
        config()->set('shieldon.trusted_proxies.preset', 'cloudflare');
        app(TwoFactorPolicy::class)->put([Role::Owner, Role::Operator], 1);

        $response = $this->getJson('/shieldon/api/system')->assertOk();
        $features = $response->json('features');

        expect(systemRow($features, 'mcp'))->toMatchArray(['value' => 'disabled', 'env' => 'SHIELDON_MCP_ENABLED', 'config' => 'shieldon.mcp.enabled', 'page' => 'api_keys'])
            ->and(systemRow($features, 'mcp_enabled'))->toMatchArray(['value' => false, 'env' => 'SHIELDON_MCP_ENABLED'])
            ->and(systemRow($features, 'mcp_package'))->toMatchArray(['value' => true, 'command' => null])
            ->and(systemRow($features, 'mcp_url')['value'])->toBe('http://localhost/shieldon/mcp')
            ->and(systemRow($features, 'rest_api'))->toMatchArray(['value' => 'available', 'env' => 'SHIELDON_API_ENABLED'])
            ->and(systemRow($features, 'rest_api_url')['value'])->toBe('http://localhost/shieldon/api/v1')
            ->and(systemRow($features, 'firewall'))->toMatchArray(['value' => true, 'env' => 'SHIELDON_ENABLED'])
            ->and(systemRow($features, 'log_retention'))->toMatchArray(['value' => 30, 'page' => 'settings', 'stored' => false, 'env' => null])
            ->and(systemRow($features, 'audit_retention')['value'])->toBe(365)
            ->and(systemRow($features, 'captcha_driver'))->toMatchArray(['value' => 'image', 'env' => 'SHIELDON_CAPTCHA_DRIVER', 'page' => 'settings'])
            ->and(systemRow($features, 'pipeline'))->toMatchArray(['value' => '6 of 11', 'config' => 'shieldon.stages', 'page' => 'components', 'stored' => false])
            ->and(systemRow($features, 'pipeline_overrides'))->toMatchArray(['value' => null, 'stored' => false, 'command' => null])
            ->and(systemRow($features, 'trusted_proxy'))->toMatchArray(['value' => 'cloudflare', 'env' => 'SHIELDON_TRUSTED_PROXY_PRESET'])
            ->and(systemRow($features, 'edge_drivers'))->toMatchArray(['value' => '', 'page' => 'edge', 'env' => 'SHIELDON_EDGE_DRIVERS'])
            ->and(systemRow($features, 'edge_cloudflare')['value'])->toBe('off')
            ->and(systemRow($features, 'alert_slack'))->toMatchArray(['value' => false, 'kind' => 'secret', 'env' => 'SHIELDON_NOTIFY_SLACK_WEBHOOK'])
            ->and(systemRow($features, 'alert_telegram')['env'])->toBe('SHIELDON_NOTIFY_TELEGRAM_TOKEN')
            ->and(systemRow($features, 'two_factor'))->toMatchArray(['value' => 'owner, operator', 'page' => 'users'])
            ->and(systemRow($features, 'queue')['value'])->toBe('sync')
            ->and(array_column($features, 'id'))->not->toContain('counter_store', 'settings_cache');

        // Every env() of config/shieldon.php, in the file's order.
        $variables = $response->json('variables');

        expect(array_column($variables, 'env'))->toBe(array_values(ConfigVariables::parse((string) file_get_contents(ConfigVariables::PACKAGE_FILE))))
            ->and(systemRow($variables, 'SHIELDON_MCP_ENABLED'))->toMatchArray(['value' => false, 'kind' => 'bool', 'config' => 'shieldon.mcp.enabled', 'page' => null])
            ->and(systemRow($variables, 'SHIELDON_PANEL_SESSION_MINUTES'))->toMatchArray(['value' => 30, 'kind' => 'number'])
            ->and(systemRow($variables, 'SHIELDON_EDGE_DRIVERS'))->toMatchArray(['page' => 'edge'])
            ->and(systemRow($variables, 'SHIELDON_CAPTCHA_DRIVER'))->toMatchArray(['page' => 'settings']);
    });

    it('says which edge firewalls are ready, and when a value stored in the panel is in force', function () {
        config()->set('shieldon.edge.drivers', 'cloudflare,aws');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        app(UpdateSettings::class)(['logs.retention_days' => 7]);
        config()->set('shieldon.notifications.routes.telegram', ['token' => '123456:telegram-token-value', 'chat_id' => '-100123']);

        $report = app(SystemReport::class)->toArray();

        expect(systemRow($report['features'], 'edge_cloudflare')['value'])->toBe('ready')
            ->and(systemRow($report['features'], 'edge_aws')['value'])->toBe('incomplete')
            ->and(systemRow($report['features'], 'edge_google')['value'])->toBe('off')
            ->and(systemRow($report['features'], 'edge_drivers')['value'])->toBe('cloudflare, aws')
            ->and(systemRow($report['features'], 'log_retention'))->toMatchArray(['value' => 7, 'stored' => true])
            ->and(systemRow($report['features'], 'alert_telegram')['value'])->toBeTrue()
            ->and(systemRow($report['variables'], 'SHIELDON_EDGE_CLOUDFLARE_API_TOKEN'))->toMatchArray(['value' => true, 'kind' => 'secret', 'page' => 'edge'])
            ->and(systemRow($report['variables'], 'SHIELDON_EDGE_GOOGLE_CREDENTIALS'))->toMatchArray(['value' => false, 'kind' => 'secret']);
    });

    it('runs the doctor\'s checks without network calls on every load', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        $this->cloudflare->seed(['1.1.1.7']);

        $health = $this->getJson('/shieldon/api/system')->assertOk()->json('health');
        $labels = array_column($health['checks'], 'label');

        expect($health['network'])->toBeFalse()
            ->and($labels)->toContain('Table shieldon_rules (rules)', 'Counter store', 'CAPTCHA driver', 'Alert routes', 'Edge firewalls', 'Admin panel sign-in')
            ->and(systemRow(array_map(fn (array $check): array => ['id' => $check['label']] + $check, $health['checks']), 'Edge cloudflare'))
            ->toMatchArray(['status' => 'ok', 'detail' => 'Cloudflare, credentials set (--edge asks it for its list)'])
            ->and($health['counts'])->toHaveKeys(['ok', 'warn', 'fail', 'skip'])
            ->and(array_sum($health['counts']))->toBe(count($health['checks']))
            ->and($this->cloudflare->requests)->toBe([]);
    });

    it('asks each edge firewall for its list only on request, with edge:test, a few times a minute', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        $this->cloudflare->seed(['1.1.1.7']);

        $health = $this->postJson('/shieldon/api/system/network-checks')->assertOk()->json('health');
        $details = array_column($health['checks'], 'detail', 'label');

        expect($health['network'])->toBeTrue()
            ->and($details['Edge cloudflare'])->toBe('Cloudflare answered: 1 entry held');

        $this->postJson('/shieldon/api/system/network-checks')->assertOk();
        $this->postJson('/shieldon/api/system/network-checks')->assertOk();
        $this->postJson('/shieldon/api/system/network-checks')->assertStatus(429);
    });

    it('refuses those without system:view, and the network checks without edge:test', function () {
        systemSignIn($this, 'viewer', Role::Viewer);
        $this->getJson('/shieldon/api/system')->assertForbidden()->assertJsonPath('permission', 'system:view');

        $this->postJson('/shieldon/api/auth/logout')->assertOk();
        systemSignIn($this, 'operator', Role::Operator);
        $this->getJson('/shieldon/api/system')->assertForbidden();

        $this->postJson('/shieldon/api/auth/logout')->assertOk();
        systemSignIn($this, 'looker', Role::Admin, Permissions::of(['system:view']));
        $this->getJson('/shieldon/api/system')->assertOk();
        $this->postJson('/shieldon/api/system/network-checks')->assertForbidden()->assertJsonPath('permission', 'edge:test');

        $this->postJson('/shieldon/api/auth/logout')->assertOk();
        $this->getJson('/shieldon/api/system')->assertUnauthorized();
        $this->get('/shieldon/system')->assertRedirect();
    });

    it('ticks system:view for Owners and Admins only', function () {
        expect(Role::Owner->preset()->has('system:view'))->toBeTrue()
            ->and(Role::Admin->preset()->has('system:view'))->toBeTrue()
            ->and(Role::Operator->preset()->has('system:view'))->toBeFalse()
            ->and(Role::Viewer->preset()->has('system:view'))->toBeFalse();
    });

    it('serves the page itself to those signed in', function () {
        systemSignIn($this, 'ops', Role::Admin);

        $this->get('/shieldon/system')->assertOk();
    });

    it('never lets a secret reach the answer', function () {
        $secrets = [
            'app' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'cloudflare' => FakeCloudflare::TOKEN,
            'aws' => 'aws-secret-access-key-value-0123456789',
            'slack' => 'https://hooks.slack.com/services/T000/B000/slack-webhook-secret-part',
            'discord' => 'https://discord.com/api/webhooks/1/discord-webhook-secret-part',
            'telegram' => '123456:telegram-bot-token-secret',
            'mail' => 'alerts-inbox@example.org',
            'captcha' => 'turnstile-secret-key-value',
            'image' => 'image-captcha-hmac-secret',
            'db' => 'database-password-value',
            'logo' => 'logo-basic-auth-password',
            'stored' => 'azure-client-secret-stored-sealed',
        ];
        config()->set('app.key', $secrets['app']);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        config()->set('shieldon.edge.providers.aws.secret_access_key', $secrets['aws']);
        config()->set('shieldon.notifications.routes', [
            'mail' => $secrets['mail'],
            'slack' => $secrets['slack'],
            'discord' => $secrets['discord'],
            'telegram' => ['token' => $secrets['telegram'], 'chat_id' => '-1001'],
        ]);
        config()->set('shieldon.captcha.drivers.turnstile.secret_key', $secrets['captcha']);
        config()->set('shieldon.captcha.drivers.image.secret', $secrets['image']);
        config()->set('database.connections.testing.password', $secrets['db']);
        config()->set('shieldon.panel.logo', 'https://admin:'.$secrets['logo'].'@cdn.example.com/logo.png');
        app(UpdateSettings::class)(['edge.providers.azure.client_secret' => $secrets['stored']]);
        // A provider that quoted a credential back in its error.
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, error: 'refused '.$secrets['aws'].', '.$secrets['stored'].' and '.FakeCloudflare::TOKEN), Carbon::now()->toDateTimeImmutable());
        systemSignIn($this, 'ops', Role::Admin);

        $body = (string) $this->getJson('/shieldon/api/system')->assertOk()->getContent();
        $network = (string) $this->postJson('/shieldon/api/system/network-checks')->assertOk()->getContent();

        foreach ($secrets as $name => $secret) {
            expect($body)->not->toContain($secret, $name)
                ->and($network)->not->toContain($secret, $name)
                ->and($body)->not->toContain(json_encode($secret), $name)
                ->and($network)->not->toContain(substr((string) json_encode($secret), 1, -1), $name);
        }

        expect($body)->toContain(SystemReport::HIDDEN)
            ->and(systemRow(json_decode($body, true)['variables'], 'SHIELDON_PANEL_LOGO'))->toMatchArray(['value' => true, 'kind' => 'secret'])
            ->and(systemRow(json_decode($body, true)['variables'], 'SHIELDON_NOTIFY_MAIL'))->toMatchArray(['value' => true, 'kind' => 'secret']);
    });

    it('hides a password that is an ordinary word in the details only, leaving the report\'s structure alone', function (string $password) {
        config()->set('database.connections.testing.password', $password);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, error: 'refused '.$password), Carbon::now()->toDateTimeImmutable());
        systemSignIn($this, 'ops', Role::Admin);

        $report = $this->getJson('/shieldon/api/system')->assertOk()->json();
        $rows = [...$report['install'], ...$report['features'], ...$report['variables']];
        $details = implode("\n", array_column($report['health']['checks'], 'detail'));

        expect(systemRow($report['install'], 'app_key'))->toMatchArray(['kind' => 'secret', 'config' => 'app.key'])
            ->and(systemRow($report['install'], 'panel_path'))->toMatchArray(['id' => 'panel_path', 'value' => '/shieldon', 'config' => 'shieldon.panel.path'])
            ->and(systemRow($report['features'], 'rest_api_url')['value'])->toEndWith('/shieldon/api/v1')
            ->and(systemRow($report['features'], 'mcp_url')['value'])->toContain('/shieldon/mcp')
            ->and(array_filter(array_column($rows, 'config'), fn (?string $key): bool => $key !== null && str_contains($key, SystemReport::HIDDEN)))->toBe([])
            ->and(array_column($rows, 'kind'))->not->toContain(SystemReport::HIDDEN)
            ->and($details)->toContain('refused '.SystemReport::HIDDEN)
            ->and($details)->not->toContain('refused '.$password);
    })->with(['secret', 'shieldon']);

    it('leaves the doctor\'s own words alone when the password is "shieldon", and hides it where outside text quotes it', function () {
        config()->set('database.connections.testing.password', 'shieldon');
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.dry_run', true);
        config()->set('shieldon.notifications.routes.telegram', ['token' => '123456:telegram-token-value', 'chat_id' => '-100123']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, error: 'refused shieldon'), Carbon::now()->toDateTimeImmutable());
        DB::table('shieldon_users')->delete();
        // A check whose exception quotes the password.
        app()->bind(CounterStore::class, fn () => throw new RuntimeException('cannot reach the store as shieldon'));

        $checks = app(SystemReport::class)->toArray()['health']['checks'];
        $details = implode("\n", array_column($checks, 'detail'));

        expect($details)->toContain('shieldon.edge.dry_run is on')
            ->and($details)->toContain('php artisan shieldon:admin create')
            ->and($details)->toContain('php artisan shieldon:alert-test')
            ->and($details)->toContain('refused '.SystemReport::HIDDEN)
            ->and($details)->toContain('cannot reach the store as '.SystemReport::HIDDEN)
            ->and($details)->not->toContain('refused shieldon')
            ->and($details)->not->toContain('store as shieldon');
    });

    it('shows the settings\' own messages as they are when the password is "shieldon"', function () {
        config()->set('database.connections.testing.password', 'shieldon');
        config()->set('shieldon.panel.auth', 'bogus');
        config()->set('shieldon.edge.drivers', 'azure,google,akamai');
        config()->set('shieldon.edge.providers.azure', ['client_id' => 'some-client']);
        config()->set('shieldon.notifications.routes.telegram', ['chat_id' => '-100123']);

        $checks = app(SystemReport::class)->toArray()['health']['checks'];
        $details = array_column($checks, 'detail', 'label');
        $all = implode("\n", $details);

        expect($details['Admin panel sign-in'])->toBe('shieldon.panel.auth must be "shieldon" or "gate", "bogus" given.')
            ->and($details['Edge azure'])->toContain('(shieldon.edge.providers.azure.')
            ->and($details['Edge google'])->toContain('shieldon.edge.providers.google')
            ->and($details['Edge akamai'])->toStartWith('"akamai" is not an edge driver')
            ->and($details['Alert route telegram'])->toContain('shieldon.notifications.routes.telegram')
            ->and($all)->not->toContain(SystemReport::HIDDEN);
    });

    it('shows a malformed database or edge section in its own words when the password is "shieldon"', function () {
        config()->set('database.connections.testing.password', 'shieldon');
        config()->set('shieldon.database.tables.rules', 'not a table');
        config()->set('shieldon.edge.drivers', ['cloudflare' => ['nested']]);

        $details = array_column(app(SystemReport::class)->toArray()['health']['checks'], 'detail', 'label');

        expect($details['Database configuration'])->toStartWith('shieldon.database.tables.rules must be')
            ->and(implode("\n", $details))->not->toContain(SystemReport::HIDDEN);
    });

    it('still hides the password where a provider\'s answer quotes it in the network checks', function () {
        config()->set('database.connections.testing.password', 'shieldon');
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        app()->instance(EdgeHttp::class, new class implements EdgeHttp
        {
            public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
            {
                return FakeCloudflare::error(403, 10000, 'Authentication error for shieldon');
            }
        });

        $details = array_column(app(SystemReport::class)->toArray(network: true)['health']['checks'], 'detail', 'label');

        expect($details['Edge cloudflare'])->toBe('Cloudflare answered with HTTP 403: 10000 Authentication error for '.SystemReport::HIDDEN);
    });

    it('quotes only a service\'s or a provider\'s error, never a setting\'s message', function () {
        $quote = fn (string $text): string => str_replace('shieldon', SystemReport::HIDDEN, $text);

        expect(AlertRoutes::describe(AlertFailed::unreachable('Slack', 'shieldon'), $quote))->toBe('Slack could not be reached ('.SystemReport::HIDDEN.').')
            ->and(AlertRoutes::describe(new InvalidAlertSetting('The token is not set.', 'telegram_token'), $quote))->not->toContain(SystemReport::HIDDEN)
            ->and(EdgeSetup::describe(EdgeSyncFailed::unreachable('Cloudflare', 'shieldon'), $quote))->toBe('Cloudflare could not be reached ('.SystemReport::HIDDEN.').')
            ->and(EdgeSetup::describe(new InvalidEdgeSetting('The tenant is not set.', 'azure_tenant_id'), $quote))->toBe('The tenant is not set. (shieldon.edge.providers.azure.tenant_id)');
    });

    it('shows the doctor\'s and the settings\' own messages as they are, and quotes the rest', function () {
        $out = new HealthReport(fn (string $text): string => str_replace('shieldon', SystemReport::HIDDEN, $text));

        expect($out->says(new HealthFailure('shieldon table')))->toBe('shieldon table')
            ->and($out->says(new InvalidSetting('shieldon.x must be set')))->toBe('shieldon.x must be set')
            ->and($out->says(new InvalidEdgeSetting('shieldon.edge.x')))->toBe('shieldon.edge.x')
            ->and($out->says(new InvalidAlertSetting('shieldon.notifications.x')))->toBe('shieldon.notifications.x')
            ->and($out->says(UnreadableSecret::sealedElsewhere('shieldon.secret')))->toContain('shieldon.secret')
            ->and($out->says(new RuntimeException('refused shieldon')))->toBe('refused '.SystemReport::HIDDEN)
            ->and($out->says(new InvalidConfig('shieldon.panel.auth')))->toBe('shieldon.panel.auth')
            ->and($out->says(new InvalidArgumentException('bad shieldon')))->toBe('bad '.SystemReport::HIDDEN);
    });

    it('quotes outside text as it is when no redaction is set, as the doctor command runs', function () {
        expect((new HealthReport)->quote('refused shieldon'))->toBe('refused shieldon')
            ->and((new HealthReport(fn (string $text): string => strtoupper($text)))->quote('refused'))->toBe('REFUSED');
    });

    it('hides a row whose whole value is a secret, and leaves out a stored credential that cannot be opened', function () {
        config()->set('database.connections.testing.password', 'database-password-value');
        config()->set('shieldon.panel.domain', 'database-password-value');
        app(UpdateSettings::class)(['edge.providers.azure.client_secret' => 'azure-client-secret-stored-sealed']);
        app()->instance(SecretBox::class, new class implements SecretBox
        {
            public function seal(string $secret): string
            {
                return $secret;
            }

            public function open(string $sealed): string
            {
                throw UnreadableSecret::sealedElsewhere();
            }
        });

        $report = app(SystemReport::class)->toArray();

        expect(systemRow($report['install'], 'panel_domain')['value'])->toBe(SystemReport::HIDDEN)
            ->and(systemRow($report['variables'], 'SHIELDON_PANEL_DOMAIN')['value'])->toBe(SystemReport::HIDDEN);
    });

    it('shows the alert throttle in force, as an environment variable sets it', function (string $window, ?int $seconds) {
        config()->set('shieldon.notifications.throttle.window', $window);

        expect(systemRow(app(SystemReport::class)->toArray()['features'], 'alert_throttle')['value'])->toBe($seconds);
    })->with([
        'off' => ['0', null],
        'seconds' => ['300', 300],
        'empty, the default' => ['', 600],
    ]);

    it('shows the alert throttle as it is when it cannot be read', function () {
        config()->set('shieldon.notifications.throttle.window', 'soon');

        expect(systemRow(app(SystemReport::class)->toArray()['features'], 'alert_throttle')['value'])->toBe('soon');
    });

    it('lists no Owners\' 2FA policy in gate mode, where the API is not served', function () {
        config()->set('shieldon.panel.auth', 'gate');
        Gate::define('viewShieldon', fn (GenericUser $user): bool => true);

        $response = $this->actingAs(new GenericUser(['id' => 1, 'name' => 'admin']))->getJson('/shieldon/api/system')->assertOk();

        expect(systemRow($response->json('features'), 'two_factor')['value'])->toBeNull()
            ->and(systemRow($response->json('features'), 'rest_api')['value'])->toBe('gate')
            ->and(systemRow($response->json('install'), 'auth_mode')['value'])->toBe('gate');
    });

    it('keeps going when the settings, the policy, the edge or the auth mode cannot be read', function () {
        Schema::drop('shieldon_settings');
        Schema::drop('shieldon_files');
        config()->set('shieldon.edge', 'nope');
        config()->set('shieldon.panel.auth', 'nonsense');
        config()->set('shieldon.api.enabled', false);
        config()->set('shieldon.logs.queue.connection', 'redis');
        config()->set('shieldon.panel.path', 'admin/waf');

        $report = app(SystemReport::class)->toArray();

        expect(systemRow($report['install'], 'auth_mode')['value'])->toBe('nonsense')
            ->and(systemRow($report['features'], 'two_factor')['value'])->toBeNull()
            ->and(systemRow($report['features'], 'edge_cloudflare')['value'])->toBe('off')
            ->and(systemRow($report['features'], 'log_retention'))->toMatchArray(['value' => 30, 'stored' => false])
            ->and(systemRow($report['features'], 'rest_api')['value'])->toBe('disabled')
            ->and(systemRow($report['features'], 'queue')['value'])->toBe('redis')
            ->and($report['health']['counts']['fail'])->toBeGreaterThan(0);

        // Signed in with Shieldon's accounts, but the policy table is gone.
        config()->set('shieldon.panel.auth', 'shieldon');
        expect(systemRow(app(SystemReport::class)->toArray()['features'], 'two_factor')['value'])->toBeNull();
    });

    it('shows a list of values joined, and a value of any other shape by its type', function () {
        config()->set('shieldon.edge.drivers', ['cloudflare', 'aws']);
        config()->set('shieldon.panel.domain', ['nested' => ['x']]);
        config()->set('shieldon.pages.contact_url', new ArrayObject);
        Schema::drop('shieldon_settings');

        $report = app(SystemReport::class)->toArray();

        expect(systemRow($report['variables'], 'SHIELDON_EDGE_DRIVERS')['value'])->toBe('cloudflare, aws')
            ->and(systemRow($report['variables'], 'SHIELDON_PANEL_DOMAIN')['value'])->toBe('1 entries')
            ->and(systemRow($report['variables'], 'SHIELDON_CONTACT_URL')['value'])->toBe('ArrayObject')
            ->and(systemRow($report['install'], 'panel_domain')['value'])->toBeNull();
    });

    it('says when the configuration and the routes are cached, and what the cached routes hold', function () {
        $report = whileCached('config', fn (): array => whileCached('routes', fn (): array => app(SystemReport::class)->toArray()));

        expect(systemRow($report['install'], 'config_cached'))->toMatchArray(['value' => true, 'command' => 'php artisan config:cache'])
            ->and(systemRow($report['install'], 'routes_cached'))->toMatchArray(['value' => true, 'command' => 'php artisan route:cache'])
            ->and(systemRow($report['features'], 'rest_api')['value'])->toBe('available')
            ->and(systemRow($report['features'], 'mcp')['value'])->toBe('available');

        // Cached routes made before the API or /mcp was there.
        app()->instance(Router::class, new Router(app('events'), app()));

        $stale = whileCached('routes', fn (): array => app(SystemReport::class)->toArray());
        config()->set('shieldon.api.enabled', false);
        $off = whileCached('routes', fn (): array => app(SystemReport::class)->toArray());

        expect(systemRow($stale['features'], 'rest_api')['value'])->toBe('not_routed')
            ->and(systemRow($stale['features'], 'mcp')['value'])->toBe('not_routed')
            ->and(systemRow($off['features'], 'rest_api')['value'])->toBe('disabled');
    });
});

describe('where data is kept', function () {
    it('names the counters\' cache store and the database of the rules, logs and settings, with their drivers', function () {
        systemSignIn($this, 'ops', Role::Admin);
        $connection = config('database.default');
        $driver = config('database.connections.'.$connection.'.driver');

        $storage = $this->getJson('/shieldon/api/system')->assertOk()->json('storage');

        expect(array_column($storage, 'id'))->toBe(['counters', 'rules', 'logs', 'settings', 'settings_cache'])
            ->and(systemRow($storage, 'counters'))->toBe([
                'id' => 'counters', 'type' => 'cache', 'store' => 'array', 'driver' => 'array', 'table' => null, 'class' => null,
                'status' => 'per_request', 'config' => 'shieldon.counters.cache_store',
            ])
            ->and(systemRow($storage, 'rules'))->toBe([
                'id' => 'rules', 'type' => 'database', 'store' => $connection, 'driver' => $driver, 'table' => 'shieldon_rules', 'class' => null,
                'status' => StorageStatus::ofDatabase($driver)->value, 'config' => 'shieldon.database.connection',
            ])
            ->and(systemRow($storage, 'logs')['table'])->toBe('shieldon_logs')
            ->and(systemRow($storage, 'settings')['table'])->toBe('shieldon_settings')
            ->and(systemRow($storage, 'settings_cache'))->toMatchArray(['store' => 'array', 'status' => 'uncached', 'config' => 'shieldon.settings.cache_store']);
    });

    it('says whether every server shares each store, from its driver', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('cache.stores.mine', ['driver' => 'mongodb']);
        config()->set('shieldon.counters.cache_store', 'file');
        config()->set('shieldon.settings.cache_store', 'mine');
        config()->set('shieldon.database.tables.rules', 'fw_rules');

        $storage = $this->getJson('/shieldon/api/system')->json('storage');

        expect(systemRow($storage, 'counters'))->toMatchArray(['store' => 'file', 'driver' => 'file', 'status' => 'single_server'])
            ->and(systemRow($storage, 'settings_cache'))->toMatchArray(['store' => 'mine', 'driver' => 'mongodb', 'status' => 'unknown'])
            ->and(systemRow($storage, 'rules')['table'])->toBe('fw_rules');

        config()->set('shieldon.counters.cache_store', 'redis');
        config()->set('shieldon.settings.cache_store', 'nowhere');
        config()->set('shieldon.database.connection', 'nowhere');

        $storage = $this->getJson('/shieldon/api/system')->json('storage');

        expect(systemRow($storage, 'counters'))->toMatchArray(['store' => 'redis', 'driver' => 'redis', 'status' => 'shared'])
            ->and(systemRow($storage, 'settings_cache'))->toMatchArray(['store' => 'nowhere', 'driver' => null, 'status' => 'undefined'])
            ->and(systemRow($storage, 'rules'))->toMatchArray(['store' => 'nowhere', 'driver' => null, 'status' => 'undefined']);
    });

    it('says an sqlite file is one server\'s, as the database or under the database cache driver', function () {
        systemSignIn($this, 'ops', Role::Admin);
        config()->set('database.connections.lite', ['driver' => 'sqlite', 'database' => ':memory:']);
        config()->set('database.connections.main', ['driver' => 'mysql']);
        config()->set('cache.stores.lite_cache', ['driver' => 'database', 'connection' => 'lite']);
        config()->set('cache.stores.main_cache', ['driver' => 'database', 'connection' => 'main']);
        config()->set('shieldon.counters.cache_store', 'lite_cache');
        config()->set('shieldon.settings.cache_store', 'main_cache');

        $storage = $this->getJson('/shieldon/api/system')->json('storage');

        expect(systemRow($storage, 'counters'))->toMatchArray(['driver' => 'database', 'status' => 'single_server'])
            ->and(systemRow($storage, 'settings_cache'))->toMatchArray(['driver' => 'database', 'status' => 'shared']);

        // Without a connection of its own, the database cache uses the app's default one.
        config()->set('cache.stores.lite_cache', ['driver' => 'database']);
        config()->set('database.default', 'lite');
        config()->set('shieldon.database.connection', 'lite');
        $this->app->forgetInstance(SystemReport::class);

        $report = app(SystemReport::class)->toArray();

        expect(systemRow($report['storage'], 'counters')['status'])->toBe('single_server')
            ->and(systemRow($report['storage'], 'rules'))->toMatchArray(['store' => 'lite', 'driver' => 'sqlite', 'status' => 'single_server']);

        config()->set('shieldon.database.connection', 'main');

        expect(systemRow(app(SystemReport::class)->toArray()['storage'], 'rules'))->toMatchArray(['store' => 'main', 'driver' => 'mysql', 'status' => 'database']);
    });

    it('names the class the app bound in place of Shieldon\'s own store', function () {
        systemSignIn($this, 'ops', Role::Admin);
        app()->instance(CounterStore::class, new InMemoryCounterStore);
        app()->instance(RuleRepository::class, new InMemoryRuleRepository);

        $storage = $this->getJson('/shieldon/api/system')->json('storage');

        expect(systemRow($storage, 'counters'))->toMatchArray(['store' => 'array', 'driver' => null, 'class' => InMemoryCounterStore::class, 'status' => 'custom'])
            ->and(systemRow($storage, 'rules'))->toMatchArray(['store' => null, 'driver' => null, 'table' => null, 'class' => InMemoryRuleRepository::class, 'status' => 'custom'])
            ->and(systemRow($storage, 'logs')['status'])->toBe(StorageStatus::ofDatabase(config('database.connections.'.config('database.default').'.driver'))->value);
    });

    it('says the database is not defined when its section is malformed', function () {
        systemSignIn($this, 'ops', Role::Admin);
        // Signed in first: the accounts are in the same database section.
        $this->app->forgetInstance(RuleRepository::class);
        config()->set('shieldon.database.connection', ['not', 'a', 'name']);

        $report = app(SystemReport::class)->toArray();

        expect(systemRow($report['storage'], 'rules'))->toMatchArray([
            'store' => config('database.default'), 'table' => null, 'class' => null, 'status' => 'undefined',
        ]);
    });

    it('judges a database connection\'s driver', function (?string $driver, StorageStatus $status) {
        expect(StorageStatus::ofDatabase($driver))->toBe($status);
    })->with([
        'mysql' => ['mysql', StorageStatus::Database],
        'pgsql' => ['pgsql', StorageStatus::Database],
        'sqlite' => ['sqlite', StorageStatus::SingleServer],
        'none' => [null, StorageStatus::Undefined],
    ]);

    it('judges a cache driver', function (?string $driver, bool $counts, StorageStatus $status, ?string $connection = null) {
        expect(StorageStatus::ofCache($driver, $counts, $connection))->toBe($status);
    })->with([
        'database on sqlite' => ['database', true, StorageStatus::SingleServer, 'sqlite'],
        'database on mysql' => ['database', true, StorageStatus::Shared, 'mysql'],
        'redis' => ['redis', true, StorageStatus::Shared],
        'memcached' => ['memcached', true, StorageStatus::Shared],
        'database' => ['database', false, StorageStatus::Shared],
        'dynamodb' => ['dynamodb', true, StorageStatus::Shared],
        'file' => ['file', true, StorageStatus::SingleServer],
        'apc' => ['apc', true, StorageStatus::SingleServer],
        'octane' => ['octane', false, StorageStatus::SingleServer],
        'array, counting' => ['array', true, StorageStatus::PerRequest],
        'null, caching' => ['null', false, StorageStatus::Uncached],
        'another' => ['mongodb', true, StorageStatus::Unknown],
        'none' => [null, true, StorageStatus::Undefined],
    ]);
});

describe('the REST API', function () {
    it('serves the System report with system:view, without the network checks', function () {
        $keys = app(ApiKeys::class);
        [, $token] = $keys->create($this->owner, 'monitor', Permissions::of(['system:view']), 30);
        [, $other] = $keys->create($this->owner, 'reader', Permissions::of(['rules:view']), 30);

        $response = $this->getJson('/shieldon/api/v1/system', ['Authorization' => 'Bearer '.$token])->assertOk();

        expect($response->json('health.network'))->toBeFalse()
            ->and(systemRow($response->json('features'), 'mcp')['value'])->toBe('available');

        $this->getJson('/shieldon/api/v1/system', ['Authorization' => 'Bearer '.$other])
            ->assertForbidden()
            ->assertJsonPath('error.permission', 'system:view');
        $this->postJson('/shieldon/api/v1/system/network-checks', [], ['Authorization' => 'Bearer '.$token])->assertNotFound();
    });
});

describe('where the variables come from', function () {
    it('reads each env() that is the value of a key, nested or not, and nothing in a list', function () {
        $source = <<<'PHP'
            <?php
            // 'commented' => env('NOT_THIS'),
            return [
                'enabled' => env('APP_SWITCH', true),
                'list' => [env('IN_A_LIST'), 'x'],
                'deep' => [
                    'inner' => [
                        'value' => (int) env("DOUBLE_QUOTED", 3),
                        'call' => strtoupper('env'),
                    ],
                    'after' => env('AFTER'),
                ],
                "quoted\\key" => env('ESCAPED'),
                'plain' => 'env',
            ];
            PHP;

        expect(ConfigVariables::parse($source))->toBe([
            'enabled' => 'APP_SWITCH',
            'deep.inner.value' => 'DOUBLE_QUOTED',
            'deep.after' => 'AFTER',
            'quoted\\key' => 'ESCAPED',
        ]);
    });

    it('reads the app\'s published file first, then the package\'s, and nothing without one', function () {
        $published = sys_get_temp_dir().'/shieldon-config-'.bin2hex(random_bytes(4)).'.php';
        file_put_contents($published, "<?php return ['mcp' => ['enabled' => env('MY_MCP')]];");

        try {
            expect((new ConfigVariables([$published, ConfigVariables::PACKAGE_FILE]))->map())->toBe(['mcp.enabled' => 'MY_MCP'])
                ->and((new ConfigVariables(['/nope.php', ConfigVariables::PACKAGE_FILE]))->file())->toBe(ConfigVariables::PACKAGE_FILE)
                ->and((new ConfigVariables(['/nope.php']))->map())->toBe([])
                ->and((new ConfigVariables(['/nope.php']))->file())->toBeNull();

            app()->instance(ConfigVariables::class, new ConfigVariables(['/nope.php']));
            app()->forgetInstance(SystemReport::class);
            $report = app(SystemReport::class)->toArray();

            expect($report['variables'])->toBe([])
                ->and($report['config_file'])->toBeNull()
                ->and(systemRow($report['features'], 'mcp')['env'])->toBeNull();

            app()->instance(ConfigVariables::class, new ConfigVariables([$published]));
            expect(app(SystemReport::class)->toArray()['config_file'])->toBe('vendor/shieldon/shieldon/config/shieldon.php');

            $inApp = app()->basePath('config/shieldon-test.php');
            @mkdir(dirname($inApp), 0777, true);
            copy($published, $inApp);
            app()->instance(ConfigVariables::class, new ConfigVariables([$inApp]));
            expect(app(SystemReport::class)->toArray()['config_file'])->toBe('config/shieldon-test.php');
        } finally {
            @unlink($published);
            @unlink(app()->basePath('config/shieldon-test.php'));
        }
    });
});

describe('the doctor', function () {
    it('collects its checks in order and counts them by status', function () {
        $report = new HealthReport;
        $report->add('One', HealthStatus::Ok, 'fine');
        $report->check('Two', fn (): string => throw new RuntimeException('broken'));
        $report->check('Three', fn (): string => 'never run', 'needs two');
        $report->add('', HealthStatus::Warn, 'more about three');

        expect(array_map(fn ($check): array => $check->toArray(), $report->checks()))->toBe([
            ['label' => 'One', 'status' => 'ok', 'detail' => 'fine'],
            ['label' => 'Two', 'status' => 'fail', 'detail' => 'broken'],
            ['label' => 'Three', 'status' => 'skip', 'detail' => 'needs two'],
            ['label' => '', 'status' => 'warn', 'detail' => 'more about three'],
        ])
            ->and($report->failed())->toBeTrue()
            ->and($report->counts())->toBe(['ok' => 1, 'warn' => 1, 'fail' => 1, 'skip' => 1])
            ->and((new HealthReport)->failed())->toBeFalse()
            ->and(HealthStatus::Skip->label())->toBe('SKIP');
    });

    it('is the same service the command prints', function () {
        $checks = app(Doctor::class)->run()->checks();

        $command = $this->artisan('shieldon:doctor');

        foreach ($checks as $check) {
            if ($check->label !== '') {
                $command->expectsOutputToContain($check->label);
            }
        }

        $command->run();
    });
});
