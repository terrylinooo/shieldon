<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Kernel as FoundationHttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Branding\Logo;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Storage\ComponentStore;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Laravel\System\Doctor;
use Shieldon\Laravel\System\HealthCheck;
use Shieldon\Tests\Core\Fakes\FakeCaptcha;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Core\Fakes\LogoFiles;
use Shieldon\Tests\Laravel\Fixtures\TrustEveryProxy;
use Shieldon\Tests\Laravel\Fixtures\TrustListedProxies;

beforeEach(function () {
    // The array store is what tests use; production must not.
    config()->set('cache.default', 'file');
    config()->set('queue.default', 'database');
});

it('passes on a working setup', function () {
    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('Table shieldon_rules (rules)')
        ->expectsOutputToContain('CAPTCHA driver')
        ->expectsOutputToContain('Shieldon is ready.')
        ->assertSuccessful();
});

it('reports missing tables plainly, and that requests fail closed', function () {
    Schema::drop('shieldon_rules');
    Schema::drop('shieldon_settings');
    config()->set('shieldon.stages', [RuleListRule::class]);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('missing: run "php artisan migrate"')
        ->expectsOutputToContain('every request fails with a database error')
        ->expectsOutputToContain('every request through the shieldon middleware fails until this is fixed, whatever the stages')
        ->expectsOutputToContain('needs the settings table')
        ->expectsOutputToContain('Shieldon is not ready.')
        ->assertFailed();
});

it('reports a database configuration it cannot use, and skips what needs the tables', function () {
    config()->set('shieldon.database.tables.rules', 'rules; DROP TABLE users');

    $this->artisan('shieldon:doctor')
        // Only the start: Laravel 12 cuts the line at the terminal width.
        ->expectsOutputToContain('Database configuration shieldon.database.tables.rules must be')
        ->expectsOutputToContain('needs the settings table')
        ->expectsOutputToContain('Shieldon is not ready.')
        ->assertFailed();
});

it('reports a counter store that does not start a new counter at 1', function () {
    $this->app->instance(CounterStore::class, new class(new InMemoryCounterStore) implements CounterStore
    {
        public function __construct(private CounterStore $inner) {}

        public function increment(string $key, int $ttl): int
        {
            return $this->inner->increment($key, $ttl) + 1;
        }

        public function get(string $key): int
        {
            return $this->inner->get($key);
        }

        public function forget(string $key): void
        {
            $this->inner->forget($key);
        }

        public function touch(string $pool, string $member, int $ttl): int
        {
            return $this->inner->touch($pool, $member, $ttl);
        }

        public function forgetPool(string $pool): void
        {
            $this->inner->forgetPool($pool);
        }
    });

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('a new counter started at 2 instead of 1')
        ->expectsOutputToContain('Shieldon is not ready.')
        ->assertFailed();
});

it('reports a counter cache store that is not defined and carries on', function () {
    config()->set('shieldon.counters.cache_store', 'missing');

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('Counter store Cache store [missing] is not defined.')
        ->expectsOutputToContain('Notification queue database')
        ->expectsOutputToContain('Shieldon is not ready.')
        ->assertFailed();
});

it('reports a notification class that is not a FirewallAlert', function () {
    config()->set('shieldon.notifications.notification', stdClass::class);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('shieldon.notifications.notification must be')
        ->assertFailed();
});

it('describes the pipeline\'s order, the stages switched against the configuration, those gone and what the judge finds', function () {
    // The file cache outlives the test: the stored order must not reach the next one.
    config()->set('cache.default', 'array');
    app(SettingsRepository::class)->put([
        'pipeline.order' => ['frequency', 'ip', 'rule_list', 'trusted_bots', 'user_agent', 'header', 'rdns', 'cookie', 'referer', 'multi_session', 'session_limit', 'component:9', 'App\\Gone'],
        'pipeline.enabled' => ['cookie'],
        'pipeline.disabled' => ['header'],
    ]);

    // One write of the output satisfies one expectation only: read it whole.
    expect(Artisan::call('shieldon:doctor'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('8 of 13 on, built')
        ->toContain('the order was saved on the Rule components page; it differs from shieldon.stages')
        ->toContain('switched on against shieldon.stages on the Rule components page: cookie')
        ->toContain('switched off against shieldon.stages on the Rule components page: header')
        ->toContain('name stages that are gone (component:9, App\\Gone)')
        ->toContain('order problem: allow_after_filter (ip, frequency)');
});

it('says the pipeline runs as configured until the Rule components page stores an order', function () {
    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('the order is the one shieldon.stages gives')
        ->assertSuccessful();
});

it('only warns of the components\' table missing while no component is switched on', function () {
    Schema::drop('shieldon_components');

    expect(Artisan::call('shieldon:doctor'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Table shieldon_components (components)')
        ->toContain('no component is switched on, so requests do not read this table yet')
        ->toContain('8 of 13 on, built')
        ->toContain('Components built in the panel')
        ->toContain('needs the components table')
        ->toContain('the order is the one shieldon.stages gives');
});

it('fails on the components\' table missing while a component is switched on', function () {
    config()->set('cache.default', 'array');
    app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:3']]);
    Schema::drop('shieldon_components');

    expect(Artisan::call('shieldon:doctor'))->toBe(1)
        ->and(Artisan::output())
        ->toContain('a component built in the panel is switched on, so every request through the shieldon middleware reads this table and fails')
        // Unread, not gone.
        ->not->toContain('stages that are gone');
});

it('says how far the lock on changes to the components holds, once there are any', function (string $driver, string $says) {
    config()->set('cache.default', $driver);
    // The file store outlives a test: start from the table.
    Cache::forget(ComponentStore::CACHE_KEY);

    expect(Artisan::call('shieldon:doctor'))->toBe(0)
        ->and(Artisan::output())->not->toContain('changes on the Rule components page lock');

    DB::table('shieldon_components')->insert(['id' => 4, 'name' => 'Admin', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => '[{"field":"path","operator":"prefix","value":"/admin"}]', 'created_at' => 0, 'updated_at' => 0]);
    Cache::forget(ComponentStore::CACHE_KEY);

    expect(Artisan::call('shieldon:doctor'))->toBe(0)
        ->and(Artisan::output())->toContain($says);
})->with([
    'array' => ['array', 'whose array driver holds no lock from one request to the next'],
    'file' => ['file', 'whose file driver locks on one server only'],
]);

it('checks every stored component, failing on one that does not fit while it is switched on', function (bool $on, int $exit, string $says) {
    config()->set('cache.default', 'array');
    DB::table('shieldon_components')->insert(['id' => 4, 'name' => 'Hand made', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => '[]', 'created_at' => 0, 'updated_at' => 0]);
    app(SettingsRepository::class)->put($on ? ['pipeline.enabled' => ['component:4']] : []);

    expect(Artisan::call('shieldon:doctor'))->toBe($exit)
        ->and(Artisan::output())
        ->toContain('Component 4 in the components table does not fit')
        ->toContain($says);
})->with([
    'switched off' => [false, 0, 'it is switched off, so it does not run'],
    'switched on' => [true, 1, 'it is switched on, so every request through the shieldon middleware fails'],
]);

it('reports a table that is not fully migrated', function () {
    config()->set('shieldon.stages', [RuleListRule::class]);
    Schema::table('shieldon_logs', fn ($table) => $table->dropColumn('user_agent'));

    // The settings table works, so what depends on it is still checked.
    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('not migrated: columns user_agent are missing')
        ->expectsOutputToContain('1 of 13 on, built')
        ->assertFailed();
});

it('reads a custom repository instead of checking its table', function () {
    $this->app->instance(RuleRepository::class, new InMemoryRuleRepository);
    Schema::drop('shieldon_rules');

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('custom '.InMemoryRuleRepository::class.', readable')
        ->assertSuccessful();
});

it('builds the CAPTCHA driver, so missing keys show up here and not for the first visitor', function (string $driver, ?string $appKey, string $message) {
    config()->set('shieldon.captcha.driver', $driver);
    config()->set('app.key', $appKey);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'image without APP_KEY' => ['image', null, 'The image CAPTCHA needs APP_KEY'],
    'proof of work without APP_KEY' => ['pow', null, 'The proof-of-work CAPTCHA needs APP_KEY or shieldon.captcha.drivers.pow.secret.'],
    'slider without APP_KEY' => ['slider', null, 'The slider CAPTCHA needs APP_KEY or shieldon.captcha.drivers.slider.secret.'],
    'reCAPTCHA without keys' => ['recaptcha', 'base64:'.base64_encode(str_repeat('k', 32)), 'The CAPTCHA site key must not be empty.'],
    'unknown driver' => ['nope', 'base64:'.base64_encode(str_repeat('k', 32)), 'Driver [nope] not supported.'],
]);

/**
 * The doctor's lines of one label, from the report: the command cuts long
 * lines at the terminal's width.
 *
 * @return list<HealthCheck>
 */
function doctorChecks(string $label): array
{
    return array_values(array_filter(app(Doctor::class)->run()->checks(), fn (HealthCheck $check): bool => $check->label === $label));
}

describe('the slider', function () {
    beforeEach(function () {
        config()->set('shieldon.captcha.driver', 'slider');
        $this->picture = tempnam(sys_get_temp_dir(), 'slider').'.png';
        imagepng(imagecreatetruecolor(1000, 500), $this->picture);
    });

    afterEach(function () {
        unlink($this->picture);
    });

    it('leaves the directory for the scaled copies to the pages served, and names the user it checked as', function () {
        $directory = sys_get_temp_dir().'/shieldon-doctor-'.bin2hex(random_bytes(4)).'/slider';
        config()->set('shieldon.captcha.drivers.slider.backgrounds', [$this->picture]);
        config()->set('shieldon.captcha.drivers.slider.cache_path', $directory);
        $user = 'user '.posix_getpwuid(posix_geteuid())['name'];

        [$check] = doctorChecks('Slider background cache');

        // A command writes no copy, so no directory a web server's user
        // could not write is left behind.
        expect($check->status)->toBe(HealthStatus::Ok)
            ->and($check->detail)->toBe(sprintf("%s is made by the first page served (%s can write %s; the web server's user must be able to write it too)", $directory, $user, sys_get_temp_dir()))
            ->and(file_exists(dirname($directory)))->toBeFalse();

        mkdir($directory, 0777, true);

        try {
            expect(doctorChecks('Slider background cache'))->toEqual([new HealthCheck('Slider background cache', HealthStatus::Ok, sprintf("%s (writable by %s; the web server's user must be able to write it too)", $directory, $user))]);

            // Made by the web server's user from a page, as on a server
            // set up right: from the console, checked as a deploy user or
            // root, that is no fault, and the line says where to look.
            chown($directory, 65534);
            chmod($directory, 0700);
            [$check] = doctorChecks('Slider background cache');

            expect($check->status)->toBe(HealthStatus::Ok)
                ->and($check->detail)->toMatch('/^'.preg_quote($directory, '/').' belongs to user \\S+, mode 0700, checked as '.preg_quote($user, '/').': /')
                ->toContain("the panel's System page (GET /system), which runs as that user")
                ->toContain('"sudo -u <web user> php artisan shieldon:doctor"');

            // On the System page, which runs as the web server's user, the
            // same directory is a fault.
            (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
            [$check] = doctorChecks('Slider background cache');

            expect($check->status)->toBe(HealthStatus::Warn)
                ->and($check->detail)->toMatch('/^'.preg_quote($directory, '/').' belongs to user \\S+, not '.preg_quote($user, '/').", who ran this check: the web server's user must be able to write it\\z/");
        } finally {
            rmdir($directory);
            rmdir(dirname($directory));
        }
    })->skip(! function_exists('posix_geteuid') || posix_geteuid() !== 0, 'Giving a directory to another user takes root.');

    it('warns on the System page when the directory for the scaled copies cannot be written', function () {
        config()->set('shieldon.captcha.drivers.slider.backgrounds', [$this->picture]);
        $user = 'user '.posix_getpwuid(posix_geteuid())['name'];
        $directory = sys_get_temp_dir().'/shieldon-doctor-'.bin2hex(random_bytes(4));
        mkdir($directory, 0500);

        try {
            // Root may write a directory whatever its mode, so a root
            // container falls back to /sys, which Docker mounts read-only.
            $cache = array_values(array_filter([$directory, '/sys'], fn (string $path): bool => is_dir($path) && ! is_writable($path)))[0] ?? null;

            if ($cache === null) {
                $this->markTestSkipped('No directory this user cannot write.');
            }

            config()->set('shieldon.captcha.drivers.slider.cache_path', $cache);
            (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

            expect(doctorChecks('Slider background cache'))->toEqual([new HealthCheck('Slider background cache', HealthStatus::Warn, sprintf("%s cannot be written by %s, so each request may decode the full backgrounds again: the web server's user must be able to write it, or set shieldon.captcha.drivers.slider.cache_path", $cache, $user))]);
        } finally {
            chmod($directory, 0700);
            rmdir($directory);
        }
    })->skip(! function_exists('posix_geteuid'), 'Naming the user takes posix.');

    it('warns when the directory for the scaled copies cannot be made', function () {
        config()->set('shieldon.captcha.drivers.slider.backgrounds', [$this->picture]);
        // Under a file, so not even root can make it.
        config()->set('shieldon.captcha.drivers.slider.cache_path', $this->picture.'/cache');
        [$check] = doctorChecks('Slider background cache');

        // A warning, not a failure: the puzzle still works. From the
        // console too: no user can make a directory under a file.
        expect($check->status)->toBe(HealthStatus::Warn)
            ->and($check->detail)->toStartWith($this->picture.'/cache is missing and user ')
            ->toContain('cannot write '.$this->picture.' to make it, so each request may decode the full backgrounds again');

        $this->artisan('shieldon:doctor')->assertSuccessful();
    });

    it('says nothing of a cache without backgrounds, and calls a null path a choice', function () {
        config()->set('shieldon.captcha.drivers.slider.cache_path', $this->picture.'/cache');

        expect(doctorChecks('Slider background cache'))->toBe([]);

        config()->set('shieldon.captcha.drivers.slider.backgrounds', [$this->picture]);
        config()->set('shieldon.captcha.drivers.slider.cache_path', null);

        expect(doctorChecks('Slider background cache'))->toEqual([new HealthCheck('Slider background cache', HealthStatus::Ok, 'off (cache_path is null): each process decodes the backgrounds once')]);
    });

    it('warns when a published view leaves out the slider\'s styles, and only for the slider', function (string $driver, string $view, ?string $missing) {
        config()->set('shieldon.captcha.driver', $driver);
        $directory = sys_get_temp_dir().'/shieldon-views-'.bin2hex(random_bytes(4));
        mkdir($directory);
        // A view published before the slider existed.
        file_put_contents($directory.'/'.$view.'.blade.php', '<html><head><style>body { margin: 0 }</style></head><body>@yield(\'content\')</body></html>');
        app('view')->getFinder()->prependNamespace('shieldon', $directory);
        app('view')->getFinder()->flush();

        try {
            $warnings = doctorChecks('Slider styles');

            if ($missing === null) {
                expect($warnings)->toBe([]);
            } else {
                expect($warnings)->toHaveCount(1)
                    ->and($warnings[0]->status)->toBe(HealthStatus::Warn)
                    ->and($warnings[0]->detail)->toStartWith('no '.$missing)
                    ->toContain($directory.'/'.$view.'.blade.php');
            }
        } finally {
            unlink($directory.'/'.$view.'.blade.php');
            rmdir($directory);
        }
    })->with([
        'the layout' => ['slider', 'layout', "@stack('styles')"],
        'the challenge page' => ['slider', 'challenge', "@push('styles') block for \$captchaStyles"],
        // Other drivers ship no styles.
        'the layout, for another driver' => ['image', 'layout', null],
    ]);

    it('finds nothing missing in the package\'s own views', function () {
        $this->artisan('shieldon:doctor')
            ->doesntExpectOutputToContain('Slider styles')
            ->assertSuccessful();
    });
});

it('accepts a driver an app added', function () {
    config()->set('shieldon.captcha.driver', 'fake');
    $this->app->make(CaptchaManager::class)->extend('fake', fn () => new FakeCaptcha);

    $this->artisan('shieldon:doctor')->assertSuccessful();
});

it('reports invalid configuration', function () {
    config()->set('shieldon.filters.frequency.per_minute', 0);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('shieldon.filters.frequency.per_minute must be at least 1, 0 given.')
        ->assertFailed();
});

describe('several servers', function () {
    beforeEach(function () {
        // A store every server would share, such as redis, held in memory here.
        Cache::extend('shared', fn () => Cache::repository(new ArrayStore));
        config()->set('cache.stores.shared', ['driver' => 'shared']);
        config()->set('cache.default', 'shared');
        config()->set('shieldon.counters.cache_store', 'array');
        config()->set('shieldon.settings.cache_store', 'shared');
        // The session filters count by the id in the cookie, which Laravel
        // keeps on any server, so a per-server session driver is fine.
        config()->set('session.driver', 'file');
        config()->set('shieldon.stages', [MultiSessionFilter::class, SessionLimitFilter::class]);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        config()->set('shieldon.edge.lock_store', 'shared');
    });

    it('says nothing when the stores are shared, whatever the session driver', function () {
        $this->artisan('shieldon:doctor')
            ->doesntExpectOutputToContain('several-servers.md')
            ->doesntExpectOutputToContain('Session driver')
            ->assertSuccessful();
    });

    it('warns, without failing, about counters kept on each server', function () {
        config()->set('cache.stores.local', ['driver' => 'file', 'path' => storage_path('framework/cache/data')]);
        config()->set('shieldon.counters.cache_store', 'local');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Counter cache store "local" uses the file driver, so each server counts on its own')
            ->assertSuccessful();
    });

    it('warns, without failing, about settings cached on each server, unless they are not cached', function () {
        config()->set('cache.default', 'file');
        config()->set('shieldon.settings.cache_store', null);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Settings cache store "file" uses the file driver: a change in the panel')
            ->assertSuccessful();

        config()->set('shieldon.settings.cache_ttl', 0);

        $this->artisan('shieldon:doctor')
            ->doesntExpectOutputToContain('Settings cache store')
            ->assertSuccessful();
    });

    it('warns, without failing, about an edge lock that is not shared, only when the edge sync is on', function (string $driver, string $message) {
        config()->set('cache.stores.local', ['driver' => $driver, 'path' => storage_path('framework/cache/data')]);
        config()->set('shieldon.edge.lock_store', 'local');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Edge sync lock store "local" uses the '.$message)
            ->assertSuccessful();

        config()->set('shieldon.edge.drivers', '');

        $this->artisan('shieldon:doctor')
            ->doesntExpectOutputToContain('Edge sync lock store')
            ->assertSuccessful();
    })->with([
        'file' => ['file', 'file driver, which locks on one server only'],
        'array' => ['array', 'array driver, which locks within one process only'],
    ]);

});

it('warns about counters in the array store and a sync queue, without failing', function () {
    config()->set('cache.default', 'array');
    config()->set('queue.default', 'sync');

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('uses the array driver')
        ->expectsOutputToContain('runs jobs during the request')
        ->expectsOutputToContain('wait for the next ban of their kind')
        ->assertSuccessful();
});

it('fails on a webhook route the alert would fail on, without showing it', function (mixed $routes, string $message) {
    config()->set('shieldon.notifications.routes', $routes);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain($message)
        ->doesntExpectOutputToContain('secretpart')
        ->assertFailed();
})->with([
    'slack over http' => [['slack' => 'http://hooks.slack.test/secretpart'], 'The Slack webhook URL must be an https URL. (shieldon.notifications.routes.slack)'],
    'half a telegram route' => [['telegram' => ['token' => '1:secretpart', 'chat_id' => null]], 'The Telegram channel needs both telegram_bot_token and telegram_chat_id. (shieldon.notifications.routes.telegram.chat_id)'],
    'routes that are no array' => ['secretpart', 'shieldon.notifications.routes must be an array'],
]);

it('keeps the other webhook routes when one has the wrong type', function () {
    config()->set('shieldon.notifications.routes', ['telegram' => '1:secretpart', 'slack' => 'https://hooks.slack.test/secretpart']);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('Alert route slack valid')
        ->expectsOutputToContain('Alert route telegram shieldon.notifications.routes.telegram must be an array with "token" and "chat_id".')
        ->assertFailed();
});

it('says which alert routes are set and how the throttle holds them back', function () {
    config()->set('shieldon.notifications.routes', ['mail' => 'ops@example.com', 'discord' => 'https://discord.test/api/webhooks/1/secretpart']);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('Alert routes mail, discord')
        ->expectsOutputToContain('Alert route discord valid')
        ->expectsOutputToContain('one alert per kind every 600 seconds')
        ->doesntExpectOutputToContain('secretpart')
        ->assertSuccessful();

    config()->set('shieldon.notifications.throttle.window', null);

    $this->artisan('shieldon:doctor')->expectsOutputToContain('off: every alert is sent')->assertSuccessful();
});

it('fails on a throttle window out of range', function () {
    config()->set('shieldon.notifications.throttle.window', -1);

    $this->artisan('shieldon:doctor')->expectsOutputToContain('shieldon.notifications.throttle: The alert window must last at least one second')->assertFailed();
});

it('says when the panel files are missing or out of date, without failing', function () {
    $published = public_path('vendor/shieldon');
    $files = new Filesystem;

    try {
        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Admin panel files not published: run "php artisan vendor:publish --tag=shieldon-assets --force"')
            ->expectsOutputToContain('Shieldon is ready.')
            ->assertSuccessful();

        $files->ensureDirectoryExists($published);
        file_put_contents($published.'/manifest.json', '{"src/main.tsx":{"file":"assets/old.js"}}');

        $this->artisan('shieldon:doctor')->expectsOutputToContain('Admin panel files out of date')->assertSuccessful();

        $files->copyDirectory(__DIR__.'/../../public', $published);

        $this->artisan('shieldon:doctor')->expectsOutputToContain('Admin panel files published')->assertSuccessful();

        config()->set('shieldon.panel.enabled', false);

        $this->artisan('shieldon:doctor')->expectsOutputToContain('Admin panel turned off')->assertSuccessful();
    } finally {
        $files->deleteDirectory($published);
    }
});

it('fails on a dashboard that would count no days or too many', function (int $days) {
    config()->set('shieldon.panel.dashboard_days', $days);

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain(sprintf('shieldon.panel.dashboard_days must be between 1 and 90, %d given', $days))
        ->assertFailed();
})->with([0, 91]);

it('says how many days the dashboard counts', function () {
    config()->set('shieldon.panel.dashboard_days', 30);

    $this->artisan('shieldon:doctor')->expectsOutputToContain('Admin panel dashboard counts 30 days');
});

it('says which logo the panel shows', function () {
    $this->artisan('shieldon:doctor')->expectsOutputToContain("Admin panel logo Shieldon's own")->assertSuccessful();

    config()->set('shieldon.panel.logo', 'images/logo.svg');
    $this->artisan('shieldon:doctor')->expectsOutputToContain('Admin panel logo shieldon.panel.logo')->assertSuccessful();

    app(LogoStore::class)->put(Logo::fromBytes(LogoFiles::SVG), 1);
    $this->artisan('shieldon:doctor')->expectsOutputToContain('Admin panel logo uploaded on the Settings screen')->assertSuccessful();
});

it('warns about a logo setting it ignores', function () {
    config()->set('shieldon.panel.logo', 'javascript:alert(1)');

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('shieldon.panel.logo must be an http(s) URL or a path under public/')
        ->expectsOutputToContain('Shieldon is ready.')
        ->assertSuccessful();
});

it('fails on a logo setting that is not a string', function () {
    config()->set('shieldon.panel.logo', ['images/logo.svg']);

    $this->artisan('shieldon:doctor')->expectsOutputToContain('shieldon.panel.logo must be a string or null')->assertFailed();
});

it('warns, without failing, when the files table is missing', function () {
    Schema::drop('shieldon_files');

    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('Admin panel logo the files table cannot be read')
        ->expectsOutputToContain('Shieldon is ready.')
        ->assertSuccessful();
});

describe('panel sign-in', function () {
    it('warns, without failing, until there is an Owner', function () {
        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Admin panel sign-in no Owner yet, so no one can sign in: run "php artisan shieldon:admin create"')
            ->assertSuccessful();

        config()->set('hashing.bcrypt.rounds', 4);
        app(Accounts::class)->create('admin', '', 'correct horse battery', Role::Owner);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Admin panel sign-in Shieldon accounts, sessions end after 30 idle minutes')
            ->assertSuccessful();
    });

    it('warns when the app\'s "auth" stands in front of Shieldon\'s own login', function () {
        config()->set('shieldon.panel.middleware', ['web', 'auth:admin']);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Admin panel middleware "auth:admin" is in shieldon.panel.middleware, so the app\'s login comes before the panel\'s own')
            ->assertSuccessful();

        config()->set('shieldon.panel.middleware', ['web']);

        $this->artisan('shieldon:doctor')->doesntExpectOutputToContain('Admin panel middleware')->assertSuccessful();
    });

    it('fails without the users table', function () {
        Schema::drop('shieldon_users');

        $this->artisan('shieldon:doctor')->expectsOutputToContain('the users table cannot be read, so no one can sign in')->assertFailed();
    });

    it('fails on a mode it does not know', function () {
        config()->set('shieldon.panel.auth', 'open');

        $this->artisan('shieldon:doctor')->expectsOutputToContain('shieldon.panel.auth must be "shieldon" or "gate", "open" given.')->assertFailed();
    });

    it('fails in gate mode until the app defines the gate, and says how permissions are granted', function () {
        config()->set('shieldon.panel.auth', 'gate');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('shieldon.panel.auth is "gate" but the app does not define the viewShieldon gate')
            ->assertFailed();

        Gate::define('viewShieldon', fn ($user): bool => true);
        $this->artisan('shieldon:doctor')->expectsOutputToContain('gate mode, the app\'s users through viewShieldon, every permission');

        Gate::define('shieldon:rules:delete', fn ($user): bool => false);
        $this->artisan('shieldon:doctor')->expectsOutputToContain('gate mode, the app\'s users through viewShieldon, 1 shieldon:* gates');
    });
});

describe('the trusted proxies', function () {
    /**
     * Run the doctor as Artisan does, with the app's HTTP kernel, and the
     * middleware set with it, not resolved yet.
     */
    $doctor = function (string $how): string {
        app()->forgetInstance(Kernel::class);

        match ($how) {
            'every proxy, withMiddleware()' => (new ApplicationBuilder(app()))
                ->withMiddleware(fn (Middleware $middleware) => $middleware->trustProxies(at: '*')),
            'listed proxies, withMiddleware()' => (new ApplicationBuilder(app()))
                ->withMiddleware(fn (Middleware $middleware) => $middleware->trustProxies(at: ['10.0.0.1', '192.168.0.0/16'])),
            'every proxy, a subclass' => app()->afterResolving(Kernel::class, fn (FoundationHttpKernel $kernel) => $kernel->setGlobalMiddleware([TrustEveryProxy::class])),
            'listed proxies, a subclass' => app()->afterResolving(Kernel::class, fn (FoundationHttpKernel $kernel) => $kernel->setGlobalMiddleware([TrustListedProxies::class])),
            'a kernel that fails' => app()->singleton(Kernel::class, fn () => new class(app(), app('router')) extends FoundationHttpKernel
            {
                public function getGlobalMiddleware(): array
                {
                    throw new RuntimeException('changed internals');
                }
            }),
            default => null,
        };

        try {
            Artisan::call('shieldon:doctor');
        } finally {
            TrustProxies::flushState();
            app()->forgetInstance(Kernel::class);
        }

        return Artisan::output();
    };

    it('warns when every address is trusted, however the app says so, from Artisan too', function (string $how) use ($doctor) {
        expect($doctor($how))->toMatch('/TrustProxies trusts every address \("\*"\): .*get any address banned \(temporary bans, escalations, the honeypot\).* WARN/');
    })->with(['every proxy, withMiddleware()', 'every proxy, a subclass']);

    it('says nothing of a list of proxies, or of none', function (string $how) use ($doctor) {
        expect($doctor($how))->not->toContain('TrustProxies trusts')->not->toContain('cannot tell')
            ->toContain('Trusted proxy preset');
    })->with(['listed proxies, withMiddleware()', 'listed proxies, a subclass', 'none']);

    it('says it cannot tell when Laravel\'s internals changed, and the rest of the checks run', function () use ($doctor) {
        expect($doctor('a kernel that fails'))
            ->toMatch('/TrustProxies cannot tell which proxies are trusted: .* OK/')
            ->toContain('Trusted proxy preset');
    });
});
