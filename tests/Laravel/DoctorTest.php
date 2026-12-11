<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Branding\Logo;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Tests\Core\Fakes\FakeCaptcha;
use Shieldon\Tests\Core\Fakes\LogoFiles;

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

it('reports a table that is not fully migrated', function () {
    config()->set('shieldon.stages', [RuleListRule::class]);
    Schema::table('shieldon_logs', fn ($table) => $table->dropColumn('user_agent'));

    // The settings table works, so what depends on it is still checked.
    $this->artisan('shieldon:doctor')
        ->expectsOutputToContain('not migrated: columns user_agent are missing')
        ->expectsOutputToContain('1 built')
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
    'reCAPTCHA without keys' => ['recaptcha', 'base64:'.base64_encode(str_repeat('k', 32)), 'The CAPTCHA site key must not be empty.'],
    'unknown driver' => ['nope', 'base64:'.base64_encode(str_repeat('k', 32)), 'Driver [nope] not supported.'],
]);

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
