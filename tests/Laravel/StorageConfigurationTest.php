<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\ShieldonServiceProvider;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;

beforeEach(function () {
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    // These tests tell the stages apart by the reason they give.
    config()->set('shieldon.pages.show_reason', true);
});

it('keeps rules, logs and settings in the database by default', function () {
    expect(app(RuleRepository::class))->toBeInstanceOf(EloquentRuleRepository::class)
        ->and(app(LogRepository::class))->toBeInstanceOf(EloquentLogRepository::class)
        ->and(app(SettingsRepository::class))->toBeInstanceOf(EloquentSettingsRepository::class)
        ->and(Schema::hasTable('shieldon_rules'))->toBeTrue()
        ->and(Schema::hasTable('shieldon_logs'))->toBeTrue()
        ->and(Schema::hasTable('shieldon_settings'))->toBeTrue();
});

it('runs its migrations from the package, and skips one the app published or every one when told to', function () {
    $migrator = app('migrator');
    $own = fn (): array => array_values(array_filter($migrator->paths(), fn (string $path) => str_contains($path, 'database/migrations/2026_')));
    expect($own())->toHaveCount(10);

    $published = database_path('migrations/2030_01_01_000000_create_shieldon_tables.php');
    copy(__DIR__.'/../../database/migrations/2026_12_11_000000_create_shieldon_tables.php', $published);

    try {
        app()->forgetInstance('migrator');
        $this->refreshApplication();
        $paths = array_values(array_filter(app('migrator')->paths(), fn (string $path) => str_contains($path, '_shieldon_')));
        expect($paths)->toHaveCount(9)
            ->and(array_filter($paths, fn (string $path) => str_ends_with($path, '_create_shieldon_tables.php')))->toBe([]);
    } finally {
        @unlink($published);
    }

    config()->set('shieldon.database.migrations', false);
    app()->forgetInstance('migrator');
    expect(array_filter(app('migrator')->paths(), fn (string $path) => str_contains($path, '_shieldon_')))->toBe([]);
});

it('publishes its migrations, for an app that changes them', function () {
    $paths = ServiceProvider::pathsToPublish(ShieldonServiceProvider::class, 'shieldon-migrations');

    expect(array_keys($paths))->toHaveCount(1)
        ->and(realpath((string) array_key_first($paths)))->toBe(realpath(__DIR__.'/../../database/migrations'));
});

it('uses the configured connection and table names', function () {
    config()->set('database.connections.other', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('shieldon.database', ['connection' => 'other', 'tables' => ['rules' => 'firewall_rules']]);
    (require __DIR__.'/../../database/migrations/2026_12_11_000000_create_shieldon_tables.php')->up();

    app(RuleRepository::class)->save(Rule::deny('192.0.2.1', Reason::ManualBan, now()->toDateTimeImmutable()));

    expect(Schema::connection('other')->hasTable('firewall_rules'))->toBeTrue()
        ->and(Schema::connection('other')->hasTable('shieldon_logs'))->toBeTrue()
        ->and(DB::connection('other')->table('firewall_rules')->count())->toBe(1)
        ->and(DB::table('shieldon_rules')->count())->toBe(0);
});

it('rejects an invalid database configuration', function (string $key, mixed $value, string $message) {
    config()->set($key, $value);

    expect(fn () => app(RuleRepository::class))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'table name with SQL' => ['shieldon.database.tables.rules', 'rules; DROP TABLE users', 'shieldon.database.tables.rules must be a table name'],
    'table name with a trailing newline' => ['shieldon.database.tables.rules', "rules\n", 'shieldon.database.tables.rules must be a table name'],
    'table name not a string' => ['shieldon.database.tables.rules', 5, 'shieldon.database.tables.rules must be a string.'],
    'connection not a name' => ['shieldon.database.connection', ['mysql'], 'shieldon.database.connection must be a connection name or null.'],
]);

it('applies manual bans and allows stored in the database', function () {
    $rules = app(RuleRepository::class);
    $rules->save(Rule::deny('127.0.0.1', Reason::ManualBan, now()->toDateTimeImmutable()));

    $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'deny', 'reason' => 'manual_ban']);

    $rules->save(Rule::allow('127.0.0.1', now()->toDateTimeImmutable()));
    config()->set('shieldon.rules.user_agent.deny_empty', true);

    $this->withHeader('User-Agent', '')->get('/page')->assertOk();
});

it('bans a client that trips a filter, then for good when it keeps hammering with escalation on', function () {
    $this->freezeTime();
    config()->set('shieldon.bans.escalation.enabled', true);
    config()->set('shieldon.filters.frequency', ['per_second' => 2, 'per_minute' => null]);

    $this->get('/page')->assertOk();
    $this->get('/page')->assertOk();
    $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'challenge', 'reason' => 'secondly_limit']);

    $rule = app(RuleRepository::class)->find('127.0.0.1');
    expect($rule?->type)->toBe(RuleType::TemporaryDeny)
        ->and($rule?->secondsLeft(now()->toDateTimeImmutable()))->toBe(3600);

    // The one-second window has passed, but the ban keeps the challenge.
    $this->travel(1)->seconds();
    for ($i = 1; $i < 10; $i++) {
        $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'challenge']);
    }

    $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'deny', 'reason' => 'secondly_limit']);

    expect(app(RuleRepository::class)->find('127.0.0.1'))
        ->type->toBe(RuleType::Deny)
        ->expiresAt->toBeNull();
});

it('follows the configured ban and escalation options', function () {
    $this->freezeTime();
    config()->set('shieldon.bans', [
        'temporary_seconds' => 60,
        'escalation' => ['enabled' => true, 'attempts' => 2, 'within' => 1, 'reset_after' => 10],
    ]);
    config()->set('shieldon.filters.frequency', ['per_second' => 1, 'per_minute' => null]);

    $this->get('/page')->assertOk();
    $this->getJson('/page')->assertJson(['action' => 'challenge']);
    expect(app(RuleRepository::class)->find('127.0.0.1')?->secondsLeft(now()->toDateTimeImmutable()))->toBe(60);

    $this->getJson('/page')->assertJson(['action' => 'challenge']);
    $this->getJson('/page')->assertJson(['action' => 'deny']);
});

it('only challenges a visitor who hammers on by default, as 2.x did', function (?array $bans) {
    $this->freezeTime();
    config()->set('shieldon.filters.frequency', ['per_second' => 1, 'per_minute' => null]);

    if ($bans !== null) {
        config()->set('shieldon.bans', $bans);
    }

    $this->get('/page')->assertOk();

    for ($i = 0; $i < 20; $i++) {
        $this->getJson('/page')->assertJson(['action' => 'challenge']);
    }

    expect(app(RuleRepository::class)->find('127.0.0.1')?->type)->toBe(RuleType::TemporaryDeny);
})->with([
    'published config' => [null],
    'no escalation section' => [['temporary_seconds' => 3600]],
]);

it('stores no ban when temporary bans are off', function () {
    $this->freezeTime();
    config()->set('shieldon.bans.temporary_seconds', null);
    config()->set('shieldon.filters.frequency', ['per_second' => 1, 'per_minute' => null]);

    $this->get('/page')->assertOk();
    $this->getJson('/page')->assertJson(['action' => 'challenge']);

    expect(app(RuleRepository::class)->count())->toBe(0);
});

it('rejects invalid ban options', function (string $key, mixed $value, string $message) {
    config()->set('shieldon.bans.escalation.enabled', true);
    config()->set($key, $value);

    expect(fn () => $this->withoutExceptionHandling()->get('/page'))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'zero ban' => ['shieldon.bans.temporary_seconds', 0, 'shieldon.bans.temporary_seconds must be at least 1, 0 given.'],
    'ban as text' => ['shieldon.bans.temporary_seconds', 'long', 'shieldon.bans.temporary_seconds must be an integer or null.'],
    'ban with a trailing newline' => ['shieldon.bans.temporary_seconds', "60\n", 'shieldon.bans.temporary_seconds must be an integer or null.'],
    'zero attempts' => ['shieldon.bans.escalation.attempts', 0, 'shieldon.bans.escalation.attempts must be at least 1, 0 given.'],
    'escalation flag' => ['shieldon.bans.escalation.enabled', 'sometimes', 'shieldon.bans.escalation.enabled must be true or false.'],
]);
