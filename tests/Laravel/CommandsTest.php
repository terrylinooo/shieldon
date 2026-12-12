<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoSchema;
use Shieldon\Laravel\Audit\AuditQuery;
use Shieldon\Laravel\Facades\Shieldon;
use Shieldon\Laravel\Inspection\PipelineChanges;
use Shieldon\Laravel\Shieldon as ShieldonService;
use Shieldon\Laravel\Storage\AuditStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    config()->set('shieldon.stages', [RuleListRule::class, FrequencyFilter::class]);
    config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => 1, 'per_hour' => null, 'per_day' => null]);
    $this->rules = app(RuleRepository::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('bans an address for good from the command line', function () {
    $this->artisan('shieldon:ban', ['ip' => '2001:DB8::1'])
        ->expectsOutputToContain('2001:db8::1 is banned for good.')
        ->assertSuccessful();

    expect($this->rules->find('2001:db8::1'))
        ->type->toBe(RuleType::Deny)
        ->reason->toBe(Reason::ManualBan)
        ->expiresAt->toBeNull();
});

it('bans an address for a number of seconds', function () {
    $this->artisan('shieldon:ban', ['ip' => '192.0.2.1', '--seconds' => '600'])
        ->expectsOutputToContain('192.0.2.1 is banned until 2023-11-14 22:23:20')
        ->assertSuccessful();

    expect($this->rules->find('192.0.2.1')?->expiresAt?->getTimestamp())->toBe(1_700_000_600);
});

it('refuses a bad address or length', function (array $arguments, string $message) {
    $this->artisan('shieldon:ban', $arguments)->expectsOutputToContain($message)->assertFailed();

    expect($this->rules->count())->toBe(0);
})->with([
    [['ip' => 'example.com'], '"example.com" is not a valid IP address.'],
    [['ip' => '192.0.2.1', '--seconds' => 'soon'], '--seconds must be a whole number of seconds.'],
    [['ip' => '192.0.2.1', '--seconds' => '0'], 'A ban must last between 1 and 3153600000 seconds'],
    [['ip' => '192.0.2.1', '--seconds' => '9999999999'], 'leave the duration out for a permanent ban'],
]);

it('unbans an address and starts its counts over, so its next request goes through', function () {
    $this->get('/page')->assertOk();
    $this->get('/page')->assertForbidden();

    expect($this->rules->find('127.0.0.1')?->type)->toBe(RuleType::TemporaryDeny);

    $this->artisan('shieldon:unban', ['ip' => '127.0.0.1'])
        ->expectsOutputToContain('The ban of 127.0.0.1 is lifted. Its filter counts start over.')
        ->assertSuccessful();

    $this->get('/page')->assertOk();
});

it('can keep the counts of an unbanned address', function () {
    $this->get('/page');
    $this->get('/page');

    $this->artisan('shieldon:unban', ['ip' => '127.0.0.1', '--keep-counters' => true])->assertSuccessful();

    // The minute that tripped is not over: the filter challenges again.
    $this->get('/page')->assertForbidden();
});

it('says so when an address was not banned', function () {
    $this->artisan('shieldon:unban', ['ip' => '192.0.2.9'])
        ->expectsOutputToContain('192.0.2.9 was not banned.')
        ->assertSuccessful();

    $this->artisan('shieldon:unban', ['ip' => 'nope'])->assertFailed();
});

it('lists the stored rules, newest first, by type and page', function () {
    $now = Carbon::now()->toDateTimeImmutable();
    $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $now->modify('-2 minutes')));
    $this->rules->save(Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $now->modify('-1 minute'), $now->modify('+1 hour')));
    $this->rules->save(Rule::allow('192.0.2.3', $now));

    $this->artisan('shieldon:list')
        ->expectsTable(['IP', 'Type', 'Reason', 'Created', 'Expires', 'Attempts'], [
            ['192.0.2.3', 'allow', 'ip_allowed', '2023-11-14 22:13:20 UTC', 'never', '0'],
            ['192.0.2.2', 'temporary_deny', 'minutely_limit', '2023-11-14 22:12:20 UTC', '2023-11-14 23:13:20 UTC', '0'],
            ['192.0.2.1', 'deny', 'manual_ban', '2023-11-14 22:11:20 UTC', 'never', '0'],
        ])
        ->expectsOutputToContain('Page 1: rules 1 to 3 of 3.')
        ->assertSuccessful();

    $this->artisan('shieldon:list', ['--type' => 'deny'])
        ->expectsTable(['IP', 'Type', 'Reason', 'Created', 'Expires', 'Attempts'], [
            ['192.0.2.1', 'deny', 'manual_ban', '2023-11-14 22:11:20 UTC', 'never', '0'],
        ])
        ->assertSuccessful();

    $this->artisan('shieldon:list', ['--limit' => '2', '--page' => '2'])
        ->expectsOutputToContain('Page 2: rules 3 to 3 of 3.')
        ->assertSuccessful();
});

it('lists nothing gracefully and refuses bad options', function () {
    $this->artisan('shieldon:list')->expectsOutputToContain('There are no rules.')->assertSuccessful();
    $this->artisan('shieldon:list', ['--type' => 'ban'])->assertFailed();
    $this->artisan('shieldon:list', ['--limit' => '0'])->assertFailed();
    $this->artisan('shieldon:list', ['--page' => '-1'])->assertFailed();
});

it('prunes expired rules and logs older than the retention', function () {
    $now = Carbon::now()->toDateTimeImmutable();
    $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now->modify('-2 hours'), $now->modify('-1 hour')));
    $this->rules->save(Rule::deny('192.0.2.2', Reason::ManualBan, $now));
    $logs = app(LogRepository::class);

    foreach ([40, 10] as $daysAgo) {
        $logs->append(new LogEntry('192.0.2.9', Action::Deny, Reason::IpDenied, $now->modify(sprintf('-%d days', $daysAgo))));
    }

    $this->artisan('shieldon:prune')
        ->expectsOutputToContain('Deleted 1 expired rule and 1 log entry older than 30 days.')
        ->assertSuccessful();

    $this->artisan('shieldon:prune', ['--log-days' => '5'])
        ->expectsOutputToContain('Deleted 0 expired rules and 1 log entry older than 5 days.')
        ->assertSuccessful();

    expect($logs->count(new LogQuery))->toBe(0)
        ->and($this->rules->count())->toBe(1);

    $this->artisan('shieldon:prune', ['--log-days' => '0'])->assertFailed();
    $this->artisan('shieldon:prune', ['--log-days' => '99999'])
        ->expectsOutputToContain('Logs must be kept between 1 and 36500 days, 99999 given.')
        ->assertFailed();
});

it('keeps every log entry when the retention is off', function () {
    config()->set('shieldon.logs.retention_days', null);

    $this->artisan('shieldon:prune')->expectsOutputToContain('Deleted 0 expired rules and 0 log entries.')->assertSuccessful();
});

it('also prunes a database counter store', function () {
    $pdo = new PDO('sqlite::memory:');
    $database = new Database($pdo);
    (new PdoSchema($database))->create();
    $this->app->instance(CounterStore::class, new PdoCounterStore($database));

    $this->artisan('shieldon:prune')->expectsOutputToContain('Deleted 0 expired counter rows.')->assertSuccessful();
});

it('publishes the config and the panel on install, not the migrations', function () {
    $config = config_path('shieldon.php');
    $assets = public_path('vendor/shieldon');

    // The paths are fixed when the provider boots, so this writes into the
    // shared testbench skeleton. The skeleton never ships a Shieldon
    // migration, so every copy is removed before and after, whatever an
    // earlier, interrupted run may have left: a leftover would be migrated
    // next to loadMigrationsFrom() and break every database test.
    $removeMigrations = static function (): void {
        foreach (glob(database_path('migrations/*_shieldon_*.php')) ?: [] as $file) {
            @unlink($file);
        }
    };

    $removeMigrations();

    try {
        // Laravel 12 lets one write of the output satisfy only one
        // expectsOutputToContain(), and the next steps come in one write:
        // read the whole output instead.
        expect(Artisan::call('shieldon:install', ['--no-interaction' => true]))->toBe(0)
            ->and(Artisan::output())
            ->toContain('php artisan migrate')
            ->toContain('php artisan shieldon:admin create');

        expect(file_exists($config))->toBeTrue()
            // "php artisan migrate" runs the package's own.
            ->and(glob(database_path('migrations/*_shieldon_*.php')))->toBe([])
            ->and(file_get_contents($assets.'/manifest.json'))->toBe(file_get_contents(__DIR__.'/../../public/manifest.json'));
    } finally {
        @unlink($config);
        (new Filesystem)->deleteDirectory($assets);
        $removeMigrations();
    }
});

it('stops installing at the first tag it cannot publish', function (string $failing, array $published) {
    $publish = new class extends Command
    {
        /** @var string */
        protected $signature = 'vendor:publish {--tag=} {--force}';

        public string $failing = '';

        /** @var list<string> */
        public array $tags = [];

        public function handle(): int
        {
            $this->tags[] = (string) $this->option('tag');

            return $this->option('tag') === $this->failing ? self::FAILURE : self::SUCCESS;
        }
    };
    $publish->failing = $failing;
    Artisan::registerCommand($publish);

    $this->artisan('shieldon:install', ['--no-interaction' => true])
        ->doesntExpectOutputToContain('Shieldon is published.')
        ->assertFailed();

    expect($publish->tags)->toBe($published);
})->with([
    'config' => ['shieldon-config', ['shieldon-config']],
    'panel assets' => ['shieldon-assets', ['shieldon-config', 'shieldon-assets']],
]);

it('reaches the actions through the facade', function () {
    expect(Shieldon::getFacadeRoot())->toBeInstanceOf(ShieldonService::class)
        ->and(Shieldon::ban('192.0.2.1')->type)->toBe(RuleType::Deny)
        ->and(Shieldon::rule('192.0.2.1')?->reason)->toBe(Reason::ManualBan)
        ->and(Shieldon::unban('192.0.2.1')?->ip)->toBe('192.0.2.1')
        ->and(Shieldon::rule('192.0.2.1'))->toBeNull();

    Shieldon::resetCounters('192.0.2.1');

    expect(Shieldon::prune(30)->rules)->toBe(0)
        ->and(Shieldon::allow('192.0.2.1', 60)->type)->toBe(RuleType::Allow)
        ->and(Shieldon::unban('192.0.2.1'))->toBeNull()
        ->and(Shieldon::revokeAllow('192.0.2.1')?->type)->toBe(RuleType::Allow)
        ->and(Shieldon::rule('192.0.2.1'))->toBeNull();
});

it('shows the pipeline and where each switch comes from', function () {
    config()->set('cache.default', 'array');
    app(SettingsRepository::class)->put(['pipeline.enabled' => ['cookie'], 'pipeline.disabled' => ['frequency']]);
    DB::table('shieldon_components')->insert(['id' => 6, 'name' => 'Hand made', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => '[]', 'created_at' => 0, 'updated_at' => 0]);

    expect(Artisan::call('shieldon:pipeline'))->toBe(0)
        ->and(Artisan::output())
        ->toMatch('/\| 1 +\| ip +\| off +\| by shieldon\.stages/')
        ->toMatch('/\| frequency +\| off +\| on the Rule components page/')
        ->toMatch('/\| cookie +\| on +\| on the Rule components page/')
        ->toContain('The order is the one shieldon.stages gives.')
        ->toContain('component:6 is left out: Component 6 in the components table does not fit');
});

it('puts the pipeline back to the configuration, audited', function () {
    config()->set('cache.default', 'array');
    app(SettingsRepository::class)->put(['pipeline.order' => ['frequency', 'rule_list'], 'pipeline.disabled' => ['frequency'], 'pipeline.enabled' => ['session_limit']]);

    // Asked first, saying what goes off; a no stores nothing.
    $this->artisan('shieldon:pipeline', ['--reset' => true])
        ->expectsOutputToContain('This switches off: session_limit.')
        ->expectsConfirmation('Put the pipeline back to shieldon.stages?', 'no')
        ->assertSuccessful();

    expect(app(SettingsRepository::class)->all())->toHaveKey('pipeline.order');

    $this->artisan('shieldon:pipeline', ['--reset' => true])
        ->expectsConfirmation('Put the pipeline back to shieldon.stages?', 'yes')
        ->expectsOutputToContain('The pipeline follows shieldon.stages again')
        ->assertSuccessful();

    $entry = app(AuditStore::class)->query(new AuditQuery(limit: 1))[0];

    expect(app(SettingsRepository::class)->all())->toBe([])
        ->and($entry->event)->toBe('components.reset')
        ->and($entry->before)->toMatchArray(['disabled' => ['frequency']]);

    $this->artisan('shieldon:pipeline', ['--reset' => true])
        ->expectsOutputToContain('Nothing was saved over shieldon.stages.')
        ->assertSuccessful();
});

it('resets without a terminal only with --force', function () {
    config()->set('cache.default', 'array');
    app(SettingsRepository::class)->put(['pipeline.disabled' => ['frequency']]);

    $this->artisan('shieldon:pipeline', ['--reset' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Run it with --force')
        ->assertFailed();

    expect(app(SettingsRepository::class)->all())->toHaveKey('pipeline.disabled');

    $this->artisan('shieldon:pipeline', ['--reset' => true, '--force' => true, '--no-interaction' => true])
        ->expectsOutputToContain('The pipeline follows shieldon.stages again')
        ->assertSuccessful();

    expect(app(SettingsRepository::class)->all())->toBe([]);
});

it('says what the order check finds once reset', function () {
    config()->set('cache.default', 'array');
    config()->set('shieldon.stages', [IpRule::class]);
    app(SettingsRepository::class)->put(['pipeline.enabled' => ['rule_list']]);

    $this->artisan('shieldon:pipeline', ['--reset' => true])
        ->expectsOutputToContain('Then the order check finds stored_rules_off (rule_list).')
        ->expectsConfirmation('Put the pipeline back to shieldon.stages?', 'yes')
        ->assertSuccessful();
});

it('waits for another change to the pipeline, and gives up', function () {
    config()->set('cache.default', 'array');
    app()->when(PipelineChanges::class)->needs('$wait')->give(0);
    $lock = Cache::lock(PipelineChanges::LOCK, 10);
    $lock->get();

    $this->artisan('shieldon:pipeline', ['--reset' => true, '--force' => true])
        ->expectsOutputToContain('Another change to the pipeline is being saved')
        ->assertFailed();

    $lock->release();
});
