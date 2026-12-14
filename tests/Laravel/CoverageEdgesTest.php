<?php

declare(strict_types=1);

use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Store as CacheStoreContract;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Inspection\PipelineCatalog;
use Shieldon\Laravel\Inspection\PipelineChanges;
use Shieldon\Laravel\Probes\ProbeSettings;
use Shieldon\Laravel\Probes\RouterPaths;
use Shieldon\Laravel\Storage\ComponentStore;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\System\Doctor;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

final class CoverageBadIdStage implements DescribedStage
{
    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'BadId',
            name: 'Bad Id',
            description: 'Invalid id',
            cost: StageCost::Memory,
            verdicts: [Action::Allow],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        return null;
    }
}

final class CoverageDupStageA implements DescribedStage
{
    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'dup_stage',
            name: 'Dup A',
            description: 'Dup A',
            cost: StageCost::Memory,
            verdicts: [Action::Allow],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        return null;
    }
}

final class CoverageDupStageB implements DescribedStage
{
    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'dup_stage',
            name: 'Dup B',
            description: 'Dup B',
            cost: StageCost::Memory,
            verdicts: [Action::Allow],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        return null;
    }
}

function registerNoLockCacheStore(): void
{
    Cache::extend('nolock', function (): CacheRepository {
        $store = new class implements CacheStoreContract
        {
            /** @var array<string, mixed> */
            private array $items = [];

            public function get($key): mixed
            {
                return $this->items[$key] ?? null;
            }

            public function many(array $keys): array
            {
                $out = [];
                foreach ($keys as $key) {
                    $out[$key] = $this->items[$key] ?? null;
                }

                return $out;
            }

            public function put($key, $value, $seconds): bool
            {
                $this->items[$key] = $value;

                return true;
            }

            public function putMany(array $values, $seconds): bool
            {
                foreach ($values as $k => $v) {
                    $this->items[$k] = $v;
                }

                return true;
            }

            public function increment($key, $value = 1): int|bool
            {
                $this->items[$key] = (int) ($this->items[$key] ?? 0) + (int) $value;

                return $this->items[$key];
            }

            public function decrement($key, $value = 1): int|bool
            {
                return $this->increment($key, -(int) $value);
            }

            public function forever($key, $value): bool
            {
                $this->items[$key] = $value;

                return true;
            }

            public function forget($key): bool
            {
                unset($this->items[$key]);

                return true;
            }

            public function flush(): bool
            {
                $this->items = [];

                return true;
            }

            public function getPrefix(): string
            {
                return '';
            }

            public function touch($key, $seconds): bool
            {
                return true;
            }
        };

        return new CacheRepository($store);
    });

    config()->set('cache.stores.nolock', ['driver' => 'nolock']);
}

test('PipelineChanges::locked and AgentRequests run without locking when cache store is not a LockProvider', function (): void {
    config()->set('hashing.bcrypt.rounds', 4);
    registerNoLockCacheStore();
    config()->set('shieldon.settings.cache_store', 'nolock');

    $changes = app(PipelineChanges::class);
    expect($changes->locked(static fn (): string => 'ok'))->toBe('ok');

    $owner = app(Accounts::class)->create('covagentadmin', 'Ada Admin', 'correct horse battery', Role::Owner);
    [, $token] = app(ApiKeys::class)->create(
        $owner,
        'careful agent',
        Permissions::of(['rules:view', 'rules:create']),
        30,
        requiresApproval: true,
    );

    $result = $this->postJson('/shieldon/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'ban_ip',
            'arguments' => (object) ['ip' => '1.2.3.4', 'seconds' => 600, 'note' => 'scanning'],
        ],
    ], [
        'Authorization' => 'Bearer '.$token,
        'Accept' => 'application/json, text/event-stream',
    ])->assertOk()->json('result.structuredContent');

    expect($result['approval']['id'] ?? null)->not->toBeNull();
});

test('ComponentStore handles update without id, refresh without cache, and cache put failures', function (): void {
    $clock = new FrozenClock(1_767_225_600);
    $noCacheStore = new ComponentStore(app('db'), $clock, cache: null);

    $component = Component::fromArray([
        'name' => 'No Id',
        'description' => '',
        'match' => 'all',
        'action' => 'deny',
        'conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => '/blocked']],
    ]);

    expect($noCacheStore->update($component))->toBeFalse();
    $noCacheStore->refresh();

    $failingStore = Mockery::mock(CacheStoreContract::class);
    $failingStore->shouldReceive('put')->once()->andThrow(new RuntimeException('cache down'));
    $failingStore->shouldReceive('forget')->once()->andReturnTrue();

    $failingCache = new CacheRepository($failingStore);
    $store = new ComponentStore(app('db'), $clock, cache: $failingCache);

    expect(fn () => $store->refresh())->toThrow(RuntimeException::class, 'cache down');
});

test('ProbeSettings::groupChoices returns empty list when setting is invalid', function (): void {
    $settings = Settings::resolve(['probes' => ['disabled_groups' => 'not-a-list']], [], new SettingsSchema([]));

    expect(ProbeSettings::groupChoices($settings, 'disabled_groups'))->toBe([]);
});

test('RouterPaths handles malformed hosts that throw in unserved and answering', function (): void {
    $paths = new RouterPaths(app(Router::class));

    $throwingRequest = new class extends Request
    {
        public function getHost(): string
        {
            throw new SuspiciousOperationException('Invalid Host');
        }
    };

    expect($paths->unserved($throwingRequest, static fn (): string => 'ran'))->toBe('ran');

    $throwingRouter = Mockery::mock(Router::class);
    $throwingRouter->shouldReceive('getRoutes')->andThrow(new RuntimeException('router error'));
    $brokenPaths = new RouterPaths($throwingRouter);

    expect($brokenPaths->answering(new Visitor('203.0.113.1', path: '/.env')))->toBeNull();
});

test('PipelineCatalog rejects invalid DescribedStage ids and duplicate ids across classes', function (): void {
    $catalog = app(PipelineCatalog::class);

    expect(fn () => $catalog->describe(CoverageBadIdStage::class))
        ->toThrow(InvalidConfig::class, 'BadId');

    config()->set('shieldon.stages', [CoverageDupStageA::class, CoverageDupStageB::class]);
    expect(fn () => $catalog->layout(app(Settings::class), []))
        ->toThrow(InvalidConfig::class, 'dup_stage');
});

test('ShieldonServiceProvider throws UnexpectedValueException when a stage binding does not implement Stage', function (): void {
    config()->set('shieldon.stages', [CoverageDupStageA::class]);
    app()->bind(CoverageDupStageA::class, static fn (): stdClass => new stdClass);

    expect(fn () => app(InspectionPipeline::class))
        ->toThrow(UnexpectedValueException::class, 'must implement');
});

test('ComponentController::update rejects non-positive ids and missing rows during update', function (): void {
    config()->set('cache.default', 'array');
    config()->set('hashing.bcrypt.rounds', 4);
    app(Accounts::class)->create('covadmin', 'Ada Admin', 'correct horse battery', Role::Owner);

    $this->postJson('/shieldon/api/auth/login', [
        'username' => 'covadmin',
        'password' => 'correct horse battery',
    ])->assertOk();

    $payload = [
        'name' => 'Block foo',
        'description' => '',
        'match' => 'all',
        'action' => 'deny',
        'conditions' => [
            ['field' => 'path', 'operator' => 'equals', 'value' => '/foo'],
        ],
    ];

    $created = $this->postJson('/shieldon/api/components', $payload)->assertCreated();
    $id = $created->json('data.id');

    $this->putJson('/shieldon/api/components/0', $payload)->assertNotFound();

    $real = app(ComponentRepository::class);
    $mock = Mockery::mock(ComponentRepository::class);
    $mock->shouldReceive('survey')->andReturnUsing(static fn () => $real->survey());
    $mock->shouldReceive('all')->andReturnUsing(static fn () => $real->all());
    $mock->shouldReceive('only')->andReturnUsing(static fn (array $ids) => $real->only($ids));
    $mock->shouldReceive('find')->andReturnUsing(static fn (int $cid) => $real->find($cid));
    $mock->shouldReceive('count')->andReturnUsing(static fn () => $real->count());
    $mock->shouldReceive('update')->once()->andReturnFalse();
    app()->instance(ComponentRepository::class, $mock);
    app()->forgetInstance(\Shieldon\Laravel\Http\Panel\ComponentController::class);
    app()->forgetInstance(PipelineChanges::class);
    foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
        $route->flushController();
    }

    $this->putJson("/shieldon/api/components/{$id}", $payload)->assertNotFound();
});

test('HoneypotCommand check and Doctor warn when cached routes hold different traps', function (): void {
    $dir = sys_get_temp_dir().'/shieldon-cached-routes-'.bin2hex(random_bytes(4));
    mkdir($dir, 0777, true);
    $trapPath = $dir.'/traps.json';

    try {
        $fileTraps = new TrapSet(
            [new Trap('/api/v1/payments/deadbeef/capture', 'payment', 'paymentsCapture')],
            new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
        );
        (new TrapFile($trapPath))->write($fileTraps);

        app()->instance('routes.cached', true);
        config()->set('shieldon.honeypot.file', $trapPath);
        app()->instance(TrapFile::class, new TrapFile($trapPath));

        $this->artisan('shieldon:honeypot', ['action' => 'check'])
            ->expectsOutputToContain('route:cache')
            ->assertSuccessful();

        $report = app(Doctor::class)->run();
        $messages = array_map(static fn ($c): string => $c->detail, $report->checks());
        expect(implode("\n", $messages))->toContain('the cached routes hold other traps than the file');
    } finally {
        app()->forgetInstance('routes.cached');
        @unlink($trapPath);
        @rmdir($dir);
    }
});

test('Doctor covers database lock store, corrupt honeypot off, missing kernel/views, and slider cache directory states', function (): void {
    $dir = sys_get_temp_dir().'/shieldon-doctor-cov-'.bin2hex(random_bytes(4));
    mkdir($dir, 0777, true);
    $bgPng = $dir.'/bg.png';
    $img = imagecreatetruecolor(400, 200);
    imagefilledrectangle($img, 0, 0, 399, 199, imagecolorallocate($img, 12, 110, 109));
    imagepng($img, $bgPng);

    try {
        // 1. Custom shared-like cache driver with a stored component hits default => null in noteChangeLock.
        registerNoLockCacheStore();
        config()->set('shieldon.settings.cache_store', 'nolock');
        app(ComponentRepository::class)->add(Component::fromArray([
            'name' => 'Lock check component',
            'description' => '',
            'match' => 'all',
            'action' => 'deny',
            'conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => '/lock-check']],
        ]));
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        config()->set('shieldon.captcha.driver', 'slider');
        config()->set('shieldon.captcha.drivers.slider.backgrounds', [$bgPng]);
        config()->set('shieldon.captcha.drivers.slider.cache_path', $dir.'/nested/deep/slider');
        app()->forgetInstance(Settings::class);
        app()->forgetInstance(PipelineLayout::class);
        app()->forgetInstance(\Shieldon\Laravel\Captcha\CaptchaManager::class);

        // 2. Honeypot off with TrapFile throwing hits catch (Throwable) in honeypotOff.
        $corruptTrap = $dir.'/corrupt-traps.json';
        file_put_contents($corruptTrap, '{not-json');
        config()->set('shieldon.honeypot.file', $corruptTrap);
        app()->bind(TrapFile::class, static function (): never {
            throw new RuntimeException('unreadable trap config');
        });
        config()->set('shieldon.stages', array_values(array_filter(
            (array) config('shieldon.stages', []),
            static fn (string $c): bool => $c !== HoneypotRule::class,
        )));
        app()->forgetInstance(PipelineLayout::class);

        $report = app(Doctor::class)->run();
        expect($report->checks())->not->toBeEmpty();
        app()->instance(TrapFile::class, new TrapFile($corruptTrap));

        // 3. Existing writable slider cache directory -> Ok.
        $writable = $dir.'/writable-slider';
        mkdir($writable, 0777, true);
        config()->set('shieldon.captcha.drivers.slider.cache_path', $writable);
        app()->forgetInstance(Settings::class);
        app()->forgetInstance(\Shieldon\Laravel\Captcha\CaptchaManager::class);
        $report2 = app(Doctor::class)->run();
        $sliderLine = collect($report2->checks())->firstWhere('label', 'Slider background cache');
        expect($sliderLine?->status)->toBe(HealthStatus::Ok);

        // 4. Existing read-only / foreign slider cache directory in console -> Ok (console note).
        $readonly = $dir.'/ro-slider';
        mkdir($readonly, 0555, true);
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            chown($readonly, 65534);
            chmod($readonly, 0700);
        }
        config()->set('shieldon.captcha.drivers.slider.cache_path', $readonly);
        app()->forgetInstance(Settings::class);
        app()->forgetInstance(\Shieldon\Laravel\Captcha\CaptchaManager::class);
        $report3 = app(Doctor::class)->run();
        $sliderConsole = collect($report3->checks())->firstWhere('label', 'Slider background cache');
        expect($sliderConsole?->status)->toBe(HealthStatus::Ok)
            ->and($sliderConsole?->detail)->toContain('GET /system');

        // 5. Existing read-only / foreign slider cache directory when NOT running in console -> Warn.
        $appProp = new ReflectionProperty(Application::class, 'isRunningInConsole');
        $prevConsole = $appProp->getValue(app());
        $appProp->setValue(app(), false);
        try {
            $report4 = app(Doctor::class)->run();
            $sliderWeb = collect($report4->checks())->firstWhere('label', 'Slider background cache');
            expect($sliderWeb?->status)->toBe(HealthStatus::Warn);
        } finally {
            $appProp->setValue(app(), $prevConsole);
            chmod($readonly, 0777);
        }

        // 6. Missing HttpKernel and view finder throwing -> Doctor handles gracefully without failing.
        $app = app();
        $origKernel = $app->make(HttpKernel::class);
        $origView = $app->make('view');
        $app->bind(HttpKernel::class, static function (): never {
            throw new RuntimeException('no http kernel');
        });
        $fakeView = new class
        {
            public function getFinder(): object
            {
                return new class
                {
                    public function find(string $name): never
                    {
                        throw new InvalidArgumentException("View [{$name}] not found.");
                    }
                };
            }
        };
        $app->instance('view', $fakeView);
        try {
            $report5 = $app->make(Doctor::class)->run();
            expect($report5->checks())->not->toBeEmpty();
        } finally {
            $app->instance(HttpKernel::class, $origKernel);
            $app->instance('view', $origView);
        }
    } finally {
        @chmod($dir.'/ro-slider', 0777);
        @rmdir($dir.'/ro-slider');
        @rmdir($dir.'/writable-slider');
        @unlink($bgPng);
        @unlink($dir.'/corrupt-traps.json');
        @rmdir($dir);
    }
});
