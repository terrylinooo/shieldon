<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Facades\Shieldon;
use Shieldon\Laravel\Settings\SettingsLoader;

beforeEach(function () {
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    config()->set('shieldon.stages', [FrequencyFilter::class]);
    config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => '5', 'per_hour' => null, 'per_day' => null]);
    config()->set('shieldon.bans.temporary_seconds', null);
});

it('applies settings stored at run time over config/shieldon.php', function () {
    Shieldon::updateSettings(['filters.frequency.per_minute' => 1]);

    $this->get('/page')->assertOk();
    $this->get('/page')->assertForbidden();
});

it('reads environment strings in config/shieldon.php as typed values', function () {
    $settings = app(Settings::class);

    expect($settings->get('filters.frequency.per_minute'))->toBe(5)
        ->and($settings->isStored('filters.frequency.per_minute'))->toBeFalse();
});

it('caches the stored settings and drops the cache when they change', function () {
    $repository = app(SettingsRepository::class);
    $loader = app(SettingsLoader::class);

    expect($loader->load()->get('filters.frequency.per_minute'))->toBe(5);

    // A write that bypasses UpdateSettings is not seen until the cache goes.
    $repository->put(['filters.frequency.per_minute' => 7]);
    expect($loader->load()->get('filters.frequency.per_minute'))->toBe(5);

    Shieldon::updateSettings(['filters.cookie.limit' => 3]);

    expect($loader->load()->get('filters.frequency.per_minute'))->toBe(7)
        ->and(Shieldon::settings()->get('filters.cookie.limit'))->toBe(3);
});

it('keeps a change when a request that read the store before it caches afterwards', function () {
    $inner = app(SettingsRepository::class);
    // The first read stands for a slow request: the change lands between
    // its read of the store and its write to the cache.
    $repository = new class($inner) implements SettingsRepository
    {
        public ?Closure $between = null;

        public function __construct(private SettingsRepository $inner) {}

        public function all(): array
        {
            $all = $this->inner->all();
            $between = $this->between;
            $this->between = null;

            if ($between !== null) {
                $between();
            }

            return $all;
        }

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->inner->get($key, $default);
        }

        public function put(array $values): void
        {
            $this->inner->put($values);
        }

        public function forget(string ...$keys): void
        {
            $this->inner->forget(...$keys);
        }
    };
    $this->app->instance(SettingsRepository::class, $repository);
    $repository->between = fn () => Shieldon::updateSettings(['filters.frequency.per_minute' => 1]);

    $slow = app(SettingsLoader::class)->load();

    expect($slow->get('filters.frequency.per_minute'))->toBe(5)
        ->and(app(SettingsLoader::class)->load()->get('filters.frequency.per_minute'))->toBe(1)
        ->and(Cache::get(SettingsLoader::CACHE_KEY))->toBe(['filters.frequency.per_minute' => 1]);
});

it('keeps the settings in the configured cache store', function () {
    config()->set('shieldon.settings.cache_store', 'file');
    Cache::store('file')->forget(SettingsLoader::CACHE_KEY);

    app(SettingsLoader::class)->load();

    expect(Cache::store('file')->get(SettingsLoader::CACHE_KEY))->toBe([])
        ->and(Cache::store('array')->get(SettingsLoader::CACHE_KEY))->toBeNull();

    Cache::store('file')->forget(SettingsLoader::CACHE_KEY);
});

it('reads the store on every load with a cache ttl of zero', function () {
    config()->set('shieldon.settings.cache_ttl', 0);
    app(SettingsRepository::class)->put(['filters.frequency.per_minute' => 7]);

    expect(app(SettingsLoader::class)->load()->get('filters.frequency.per_minute'))->toBe(7)
        ->and(Cache::get(SettingsLoader::CACHE_KEY))->toBeNull();

    // A change does not fill the cache either.
    Shieldon::updateSettings(['filters.frequency.per_minute' => 3]);

    expect(app(SettingsLoader::class)->load()->get('filters.frequency.per_minute'))->toBe(3)
        ->and(Cache::get(SettingsLoader::CACHE_KEY))->toBeNull();
});

it('drops the cached settings when it cannot read them again after a change', function () {
    $this->app->instance(SettingsRepository::class, new class implements SettingsRepository
    {
        public function all(): array
        {
            throw new RuntimeException('The settings table is gone.');
        }

        public function get(string $key, mixed $default = null): mixed
        {
            return $default;
        }

        public function put(array $values): void {}

        public function forget(string ...$keys): void {}
    });
    Cache::put(SettingsLoader::CACHE_KEY, ['filters.frequency.per_minute' => 1]);

    expect(fn () => app(SettingsLoader::class)->refresh())->toThrow(RuntimeException::class, 'The settings table is gone.')
        ->and(Cache::has(SettingsLoader::CACHE_KEY))->toBeFalse();
});

it('forgets a stored setting so config/shieldon.php applies again', function () {
    Shieldon::updateSettings(['filters.frequency.per_minute' => 1]);
    Shieldon::updateSettings([], ['filters.frequency.per_minute']);

    expect(Shieldon::settings()->get('filters.frequency.per_minute'))->toBe(5);
});

it('refuses settings that are not editable or do not fit, and stores nothing', function (array $values) {
    expect(fn () => Shieldon::updateSettings($values))->toThrow(InvalidArgumentException::class)
        ->and(app(SettingsRepository::class)->all())->toBe([]);
})->with([
    'a stage class' => [['stages' => ['App\\Evil']]],
    'a connection' => [['database.connection' => 'other']],
    'a zero limit' => [['filters.frequency.per_minute' => 0]],
    'escalation windows reversed' => [['bans.escalation.within' => 3600]],
]);

it('fails loudly on a stored value edited by hand', function () {
    app(SettingsRepository::class)->put(['filters.frequency.per_minute' => 'lots']);

    expect(fn () => $this->withoutExceptionHandling()->get('/page'))
        ->toThrow(InvalidArgumentException::class, 'shieldon.filters.frequency.per_minute (stored) must be an integer or null.');
});

it('refuses a CAPTCHA driver that cannot be built, and stores nothing', function (string $driver, string $message) {
    config()->set('shieldon.captcha.drivers.recaptcha.site_key', '');

    expect(fn () => Shieldon::updateSettings(['captcha.driver' => $driver]))->toThrow(InvalidArgumentException::class, $message)
        ->and(app(SettingsRepository::class)->all())->toBe([]);
})->with([
    'not registered' => ['hcaptha', 'The CAPTCHA driver "hcaptha" cannot be used: Driver [hcaptha] not supported.'],
    'without keys' => ['recaptcha', 'The CAPTCHA site key must not be empty.'],
]);

it('takes the CAPTCHA driver from the stored settings', function () {
    config()->set('shieldon.captcha.drivers.turnstile', ['site_key' => 'site', 'secret_key' => 'secret']);
    Shieldon::updateSettings(['captcha.driver' => 'turnstile']);

    expect(app(CaptchaManager::class)->getDefaultDriver())->toBe('turnstile');
});
