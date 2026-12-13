<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Actions\AllowIp;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Edge\EdgeRunner;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Edge\HttpEdgeHttp;
use Shieldon\Laravel\Events\LaravelEventDispatcher;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\ShieldonServiceProvider;
use Shieldon\Tests\Core\Fakes\FakeAwsWaf;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Laravel\Fixtures\LocklessStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_765_000_000));
    $this->cloudflare = new FakeCloudflare;
    $this->cloudflare->pendingPolls = 0;
    app()->instance(EdgeHttp::class, $this->cloudflare);
    $this->rules = app(RuleRepository::class);
    $this->now = Carbon::now()->toDateTimeImmutable();
});

afterEach(function () {
    Carbon::setTestNow();
});

function configureCloudflare(array $extra = []): void
{
    config()->set('shieldon.edge.drivers', 'cloudflare');
    config()->set('shieldon.edge.providers.cloudflare', [
        'api_token' => FakeCloudflare::TOKEN,
        'account_id' => FakeCloudflare::ACCOUNT,
        'list_id' => FakeCloudflare::LIST,
        ...$extra,
    ]);
}

describe('HttpEdgeHttp', function () {
    it('sends the request without following redirects and reads the answer', function () {
        Http::fake(['*' => Http::response('{"ok":true}', 200, ['X-Thing' => ['a', 'b']])]);

        $response = (new HttpEdgeHttp(app(HttpFactory::class), 3))->send('Fake', 'POST', 'https://api.example.test/x', [
            'Authorization' => 'Bearer secret',
            'content-type' => 'application/x-amz-json-1.1',
        ], '{"a":1}');

        expect($response->status)->toBe(200)
            ->and($response->json())->toBe(['ok' => true])
            ->and($response->header('x-thing'))->toBe('a, b');

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->header('Authorization') === ['Bearer secret']
            && $request->header('Content-Type') === ['application/x-amz-json-1.1']
            && $request->body() === '{"a":1}');
    });

    it('sends a request without a body, and answers any status', function () {
        Http::fake(['*' => Http::response('nope', 403)]);

        $response = (new HttpEdgeHttp(app(HttpFactory::class)))->send('Fake', 'GET', 'https://api.example.test/x');

        expect($response->status)->toBe(403)->and($response->body)->toBe('nope');
    });

    it('names a failure without the request', function (Throwable $thrown, string $message) {
        Http::fake(fn () => throw $thrown);

        expect(fn () => (new HttpEdgeHttp(app(HttpFactory::class)))->send('Fake', 'GET', 'https://secret.example.test/token-in-url'))
            ->toThrow(EdgeSyncFailed::class, $message);
    })->with([
        'connection' => [new ConnectionException('cURL error: https://secret.example.test/token-in-url'), 'Fake could not be reached (network error).'],
        'named' => [new RuntimeException('https://secret.example.test/token-in-url'), 'Fake could not be reached (RuntimeException).'],
        'anonymous' => [new class('https://secret.example.test') extends RuntimeException {}, 'Fake could not be reached.'],
    ]);

    it('refuses an answer longer than the PSR-18 one reads', function () {
        Http::fake(['*' => Http::response(str_repeat('x', 16 * 1024 * 1024 + 1))]);

        (new HttpEdgeHttp(app(HttpFactory::class)))->send('Fake', 'GET', 'https://api.example.test/x');
    })->throws(EdgeSyncFailed::class, 'an answer longer than 16777216 bytes');

    it('is what the edge drivers use by default', function () {
        app()->forgetInstance(EdgeHttp::class);
        app()->offsetUnset(EdgeHttp::class);
        (new ShieldonServiceProvider(app()))->register();

        expect(app(EdgeHttp::class))->toBeInstanceOf(HttpEdgeHttp::class);
    });
});

describe('EdgeSetup', function () {
    it('reads the drivers from a list or names separated by commas', function (mixed $drivers, array $expected) {
        config()->set('shieldon.edge.drivers', $drivers);

        expect(app(EdgeSetup::class)->drivers())->toBe($expected);
    })->with([
        'string' => [' Cloudflare, aws,,cloudflare ', ['cloudflare', 'aws']],
        'list' => [['google', 'Azure'], ['google', 'azure']],
        'gcp for google' => ['gcp,google,aws', ['google', 'aws']],
        'empty' => ['', []],
        'null' => [null, []],
    ]);

    it('builds the listed drivers and says what is wrong with the others, naming their config keys', function () {
        config()->set('shieldon.edge.drivers', 'cloudflare,aws,google,akamai');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => 'nope']);
        config()->set('shieldon.edge.providers.aws', ['access_key_id' => '', 'secret_access_key' => null]);

        [$built, $failed] = app(EdgeSetup::class)->providers();

        expect($built)->toBe([])
            ->and($failed)->toBe([
                'akamai' => '"akamai" is not an edge driver; use cloudflare, aws, google, azure.',
                'cloudflare' => 'The Cloudflare list id must be 32 hexadecimal characters. (shieldon.edge.providers.cloudflare.list_id)',
                // The default location makes Google's settings incomplete, not empty.
                'google' => 'The Google Cloud Armor edge needs google_credentials and an address group. (shieldon.edge.providers.google.credentials)',
                'aws' => 'The AWS WAF edge has no credentials: set them on the panel\'s Edge firewalls page or in .env (shieldon.edge.providers.aws, docs/3.x/edge-firewalls.md).',
            ])
            ->and(app(EdgeSetup::class)->providers())->toBe([$built, $failed]);
    });

    it('describes a setting at fault by its configuration key', function (Throwable $e, string $message) {
        expect(EdgeSetup::describe($e))->toBe($message);
    })->with([
        'cap' => [new InvalidEdgeSetting('Too few.', 'max_entries'), 'Too few. (shieldon.edge.max_entries)'],
        'allow list' => [new InvalidEdgeSetting('Bad.', 'allowed'), 'Bad. (shieldon.rules.ip.allow)'],
        'no key' => [new InvalidEdgeSetting('No name.'), 'No name.'],
        'other' => [new RuntimeException('secret'), 'RuntimeException'],
    ]);

    it('leaves out the allow list in force and never_block, and asks TrustedBotRule when it is a stage', function (array $stages, bool $skipBots) {
        configureCloudflare();
        config()->set('shieldon.edge.never_block', ['8.8.8.0/24']);
        config()->set('shieldon.rules.ip.allow', ['9.9.9.9']);
        config()->set('shieldon.stages', $stages);
        config()->set('shieldon.edge.skip_trusted_bots', $skipBots);
        $safety = app(EdgeSetup::class)->safety();

        expect($safety->exclusion(new EdgeEntry('8.8.8.8'))?->value)->toBe('never_block')
            ->and($safety->exclusion(new EdgeEntry('9.9.9.9'))?->value)->toBe('allowed')
            ->and($safety->exclusion(new EdgeEntry('1.1.1.1')))->toBeNull();
    })->with([
        'with the bot rule' => [[TrustedBotRule::class], true],
        'bots not skipped' => [[TrustedBotRule::class], false],
        'without it' => [[], true],
    ]);
});

describe('shieldon:edge-sync', function () {
    it('says when no edge is configured', function () {
        $this->artisan('shieldon:edge-sync')
            ->expectsOutputToContain('No edge firewall is configured')
            ->assertSuccessful();
    });

    it('pushes the permanent bans, records the run and removes what the list should not hold', function () {
        configureCloudflare();
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::temporaryDeny('1.1.1.8', Reason::MinutelyLimit, $this->now, $this->now->modify('+1 hour')));
        $this->cloudflare->seed(['2.2.2.2']);

        $this->artisan('shieldon:edge-sync')
            ->expectsOutputToContain('cloudflare (Cloudflare): 1 added, 1 removed, 0 unchanged')
            ->assertSuccessful();

        $syncs = app(EdgeStateRepository::class)->syncs();

        expect($this->cloudflare->ips())->toBe(['1.1.1.7'])
            ->and($syncs)->toHaveCount(1)
            ->and($syncs[0]->added)->toBe(1)
            ->and($syncs[0]->held)->toBe(1)
            ->and(app(EdgeStateRepository::class)->holders(['1.1.1.7/32']))->toBe(['1.1.1.7/32' => ['cloudflare']]);
    });

    it('only reports on a dry run, listing the changes when verbose', function () {
        configureCloudflare();
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        $this->cloudflare->seed(['2.2.2.2']);

        $this->artisan('shieldon:edge-sync', ['--dry-run' => true, '-v' => true])
            ->expectsOutputToContain('Dry run: nothing is changed.')
            ->expectsOutputToContain('would add 1 and remove 1')
            ->expectsOutputToContain('+ 1.1.1.7/32')
            ->expectsOutputToContain('- 2.2.2.2/32')
            ->assertSuccessful();

        expect($this->cloudflare->ips())->toBe(['2.2.2.2'])
            ->and(app(EdgeStateRepository::class)->syncs())->toBe([]);
    });

    it('stays a dry run while shieldon.edge.dry_run is on', function () {
        configureCloudflare();
        config()->set('shieldon.edge.dry_run', true);
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));

        $this->artisan('shieldon:edge-sync')
            ->expectsOutputToContain('Dry run (shieldon.edge.dry_run)')
            ->assertSuccessful();

        expect($this->cloudflare->ips())->toBe([]);
    });

    it('exits with 1 when a provider fails, without showing a credential', function () {
        configureCloudflare();
        config()->set('shieldon.edge.drivers', 'cloudflare,aws');
        config()->set('shieldon.edge.providers.aws', ['access_key_id' => 'AKIDEXAMPLE', 'secret_access_key' => 'very-secret-key', 'region' => 'us-east-1']);

        $this->artisan('shieldon:edge-sync')
            ->expectsOutputToContain('aws (AWS WAF): 0 added, 0 removed, 0 unchanged; failed:')
            ->doesntExpectOutputToContain('very-secret-key')
            ->assertFailed();

        expect(array_map(fn ($sync) => $sync->name, app(EdgeStateRepository::class)->syncs()))->toBe(['aws', 'cloudflare']);
    });

    it('cannot start with a malformed never_block', function () {
        configureCloudflare();
        config()->set('shieldon.edge.never_block', ['not an address']);

        $this->artisan('shieldon:edge-sync')
            ->expectsOutputToContain('The edge sync could not start: shieldon.edge.never_block: "not an address" is not a valid IP address or CIDR range.')
            ->assertFailed();
    });

    it('skips while another sync holds the lock', function () {
        configureCloudflare();
        $lock = Cache::lock(EdgeRunner::LOCK, 60);
        $lock->get();

        try {
            $this->artisan('shieldon:edge-sync')
                ->expectsOutputToContain('Another edge sync is running; this one is skipped.')
                ->assertSuccessful();
        } finally {
            $lock->release();
        }
    });

    it('runs without a lock on a store that has none', function () {
        configureCloudflare();
        config()->set('cache.stores.lockless', ['driver' => 'lockless']);
        config()->set('shieldon.edge.lock_store', 'lockless');
        Cache::extend('lockless', fn () => Cache::repository(new LocklessStore));
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));

        $this->artisan('shieldon:edge-sync')->assertSuccessful();

        expect($this->cloudflare->ips())->toBe(['1.1.1.7']);
    });
});

describe('queued syncs', function () {
    beforeEach(function () {
        configureCloudflare();
        config()->set('shieldon.edge.delay', 15);
        config()->set('shieldon.edge.queue', ['connection' => 'database', 'name' => 'edge']);
        Bus::fake([SyncEdgeFirewall::class]);
    });

    it('queues one delayed job for a burst of permanent bans', function () {
        app(BanIp::class)('1.1.1.7');
        app(BanIp::class)('1.1.1.8', 600);

        Bus::assertDispatchedTimes(SyncEdgeFirewall::class, 1);
        Bus::assertDispatched(SyncEdgeFirewall::class, fn (SyncEdgeFirewall $job): bool => $job->delay === 15 && $job->connection === 'database' && $job->queue === 'edge');
    });

    it('queues a sync for an unban, an allow, an escalation and pruned rules', function (Closure $change) {
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::deny('1.1.1.9', Reason::ManualBan, $this->now->modify('-10 seconds'), $this->now->modify('-1 second')));

        $change();

        Bus::assertDispatchedTimes(SyncEdgeFirewall::class, 1);
    })->with([
        'unban' => fn () => app(UnbanIp::class)('1.1.1.7'),
        'allow' => fn () => app(AllowIp::class)('1.1.1.7'),
        'escalation' => fn () => app(LaravelEventDispatcher::class)->dispatch(new BanEscalated(new Visitor('1.1.1.7'), Reason::MinutelyLimit, 10, Carbon::now()->toDateTimeImmutable())),
        'prune' => fn () => app(PruneExpired::class)(null),
        'a honeypot ban for good' => fn () => app(LaravelEventDispatcher::class)->dispatch(new IpBanned(Rule::deny('1.1.1.8', Reason::Honeypot, Carbon::now()->toDateTimeImmutable()), false)),
        'allow list stored' => fn () => app(UpdateSettings::class)(['rules.ip.allow' => ['1.1.1.7']]),
        'allow list forgotten' => function (): void {
            app(SettingsRepository::class)->put(['rules.ip.allow' => ['1.1.1.7']]);
            app(UpdateSettings::class)([], ['rules.ip.allow']);
        },
    ]);

    it('queues nothing for what is never pushed, or when told not to', function (Closure $change) {
        $change();

        Bus::assertNotDispatched(SyncEdgeFirewall::class);
    })->with([
        'a temporary ban' => function (): void {
            $now = Carbon::now()->toDateTimeImmutable();
            app(LaravelEventDispatcher::class)->dispatch(new IpBanned(Rule::temporaryDeny('1.1.1.7', Reason::MinutelyLimit, $now, $now->modify('+1 hour')), false));
        },
        'a honeypot ban of a day' => function (): void {
            $now = Carbon::now()->toDateTimeImmutable();
            app(LaravelEventDispatcher::class)->dispatch(new IpBanned(Rule::deny('1.1.1.7', Reason::Honeypot, $now, $now->modify('+1 day')), false));
        },
        'nothing pruned' => fn () => app(PruneExpired::class)(null),
        'another setting' => fn () => app(UpdateSettings::class)(['rules.ip.deny' => ['1.1.1.7']]),
        'sync_on_change off' => function (): void {
            config()->set('shieldon.edge.sync_on_change', false);
            app(BanIp::class)('1.1.1.7');
        },
        'no edge' => function (): void {
            config()->set('shieldon.edge.drivers', '');
            app(BanIp::class)('1.1.1.7');
        },
    ]);

    it('reports a queue that is down and lets the next ban try again', function () {
        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once()->with(Mockery::on(fn (Throwable $e): bool => $e->getMessage() === 'queue down'));
        $bus = Mockery::mock(Dispatcher::class);
        $bus->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue down'));
        $listener = new QueueEdgeSync(app(EdgeSetup::class), $bus, app('cache'), $handler);

        $listener->handle(new IpBanned(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now), true));

        expect(Cache::has(QueueEdgeSync::PENDING))->toBeFalse();
    });
});

describe('SyncEdgeFirewall', function () {
    it('runs the sync and lets the next ban queue another', function () {
        configureCloudflare();
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        Cache::add(QueueEdgeSync::PENDING, 1, 60);

        app()->call([new SyncEdgeFirewall, 'handle']);

        expect($this->cloudflare->ips())->toBe(['1.1.1.7'])
            ->and(Cache::has(QueueEdgeSync::PENDING))->toBeFalse();
    });

    it('does nothing once no edge is configured', function () {
        app()->call([new SyncEdgeFirewall, 'handle']);

        expect($this->cloudflare->requests)->toBe([]);
    });

    it('reports each provider that failed', function () {
        configureCloudflare();
        $this->cloudflare->failWith = 'list full';
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once()->with(Mockery::on(fn (Throwable $e): bool => $e instanceof EdgeSyncFailed
            && str_contains($e->getMessage(), 'the sync of "cloudflare" failed: Cloudflare could not apply the change')));
        app()->instance(ExceptionHandler::class, $handler);

        app()->call([new SyncEdgeFirewall, 'handle']);
    });

    it('queues a new job while another sync runs', function () {
        configureCloudflare();
        config()->set('shieldon.edge.queue', ['connection' => 'database', 'name' => 'edge']);
        Bus::fake([SyncEdgeFirewall::class]);
        $lock = Cache::lock(EdgeRunner::LOCK, 60);
        $lock->get();

        try {
            app()->call([new SyncEdgeFirewall, 'handle']);
        } finally {
            $lock->release();
        }

        Bus::assertDispatchedTimes(SyncEdgeFirewall::class, 1);
        Bus::assertDispatched(SyncEdgeFirewall::class, fn (SyncEdgeFirewall $job): bool => $job->delay === SyncEdgeFirewall::RETRY_AFTER
            && $job->connection === 'database' && $job->queue === 'edge');
        expect($this->cloudflare->requests)->toBe([])
            ->and(Cache::has(QueueEdgeSync::PENDING))->toBeTrue();
    });

    it('runs the sync on a real worker once the lock is free', function () {
        configureCloudflare();
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database', ['driver' => 'database', 'connection' => 'testing', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90]);
        config()->set('queue.failed.driver', 'null');
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        $handler = Mockery::mock(ExceptionHandler::class)->shouldIgnoreMissing();
        $handler->shouldNotReceive('report');
        app()->instance(ExceptionHandler::class, $handler);
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        $lock = Cache::lock(EdgeRunner::LOCK, 60);
        $lock->get();

        try {
            app(BanIp::class)('1.1.1.8');
            Carbon::setTestNow(Carbon::now()->addSeconds(app(EdgeSetup::class)->delay()));
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        } finally {
            $lock->release();
        }

        // The busy run queued the next one, which runs after RETRY_AFTER.
        expect($this->cloudflare->requests)->toBe([])
            ->and(DB::table('jobs')->count())->toBe(1);

        Carbon::setTestNow(Carbon::now()->addSeconds(SyncEdgeFirewall::RETRY_AFTER));
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();

        expect($this->cloudflare->ips())->toBe(['1.1.1.7', '1.1.1.8'])
            ->and(DB::table('jobs')->count())->toBe(0);
    });
});

describe('panel', function () {
    beforeEach(function () {
        config()->set('shieldon.panel.auth', 'gate');
        Gate::define('viewShieldon', fn (): bool => true);
        $this->admin = new GenericUser(['id' => 1, 'name' => 'admin']);
    });

    it('shows how the edge is set up and the last sync of each provider', function () {
        configureCloudflare();
        config()->set('shieldon.edge.drivers', 'cloudflare,akamai');
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, added: 2, excluded: ['reserved' => 1], held: ['1.1.1.7/32']), $this->now);

        $this->actingAs($this->admin)->getJson('/shieldon/api/edge')
            ->assertOk()
            ->assertExactJson([
                'drivers' => ['cloudflare', 'akamai'],
                'dry_run' => false,
                'max_entries' => 1000,
                'problems' => ['akamai' => '"akamai" is not an edge driver; use cloudflare, aws, google, azure.'],
                'syncs' => [[
                    'name' => 'cloudflare',
                    'provider' => 'Cloudflare',
                    'synced_at' => '2025-12-06T05:46:40+00:00',
                    'succeeded' => true,
                    'added' => 2,
                    'removed' => 0,
                    'unchanged' => 0,
                    'duplicates' => 0,
                    'excluded' => ['reserved' => 1],
                    'over_cap' => 0,
                    'held' => 1,
                    'error' => null,
                ]],
                'trusted_proxy' => null,
            ]);
    });

    it('shows a providers section it cannot read as a problem', function () {
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers', 'nope');

        $this->actingAs($this->admin)->getJson('/shieldon/api/edge')
            ->assertOk()
            ->assertJsonPath('problems.edge', 'InvalidConfig');
    });

    it('still shows the setup when the sync state cannot be read', function () {
        Schema::drop('shieldon_edge_syncs');

        $this->actingAs($this->admin)->getJson('/shieldon/api/edge')
            ->assertOk()
            ->assertJsonPath('drivers', [])
            ->assertJsonPath('syncs', null)
            ->assertJsonPath('problems', []);
    });

    it('shows where each permanent ban stands at the edge', function () {
        configureCloudflare();
        config()->set('shieldon.edge.drivers', 'cloudflare,aws');
        config()->set('shieldon.edge.never_block', ['2.2.2.2']);
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::deny('1.1.1.8', Reason::ManualBan, $this->now->modify('-1 second')));
        $this->rules->save(Rule::deny('1.1.1.9', Reason::ManualBan, $this->now->modify('-2 seconds')));
        $this->rules->save(Rule::deny('2.2.2.2', Reason::ManualBan, $this->now->modify('-3 seconds')));
        $this->rules->save(Rule::allow('3.3.3.3', $this->now->modify('-4 seconds')));
        $state = app(EdgeStateRepository::class);
        $state->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['1.1.1.7/32', '1.1.1.8/32']), $this->now);
        $state->record(new EdgeSyncResult('aws', 'AWS WAF', false, held: ['1.1.1.7/32']), $this->now);

        $response = $this->actingAs($this->admin)->getJson('/shieldon/api/rules')->assertOk();

        expect(array_column($response->json('data'), 'edge', 'ip'))->toBe([
            '1.1.1.7' => ['state' => 'synced', 'reason' => null, 'providers' => ['cloudflare' => 'synced', 'aws' => 'synced']],
            '1.1.1.8' => ['state' => 'partial', 'reason' => null, 'providers' => ['cloudflare' => 'synced', 'aws' => 'pending']],
            '1.1.1.9' => ['state' => 'pending', 'reason' => null, 'providers' => ['cloudflare' => 'pending', 'aws' => 'pending']],
            '2.2.2.2' => ['state' => 'excluded', 'reason' => 'never_block', 'providers' => ['cloudflare' => 'excluded', 'aws' => 'excluded']],
            '3.3.3.3' => null,
        ]);
    });

    it('shows a ban a provider cannot hold as kept off it', function () {
        configureCloudflare();
        config()->set('shieldon.edge.drivers', 'cloudflare,aws');
        config()->set('shieldon.edge.providers.aws', [
            'access_key_id' => FakeAwsWaf::KEY,
            'secret_access_key' => FakeAwsWaf::SECRET,
            'region' => 'us-east-1',
            'ipv4_set_name' => 'shieldon-v4',
            'ipv4_set_id' => FakeAwsWaf::V4_ID,
        ]);
        $this->rules->save(Rule::deny('2001:db8:1::7', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::deny('2606:4700::7', Reason::ManualBan, $this->now->modify('-1 second')));
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['2606:4700::7/128']), $this->now);

        $response = $this->actingAs($this->admin)->getJson('/shieldon/api/rules')->assertOk();

        expect(array_column($response->json('data'), 'edge', 'ip'))->toBe([
            '2001:db8:1::7' => ['state' => 'excluded', 'reason' => 'reserved', 'providers' => ['cloudflare' => 'excluded', 'aws' => 'excluded']],
            '2606:4700::7' => ['state' => 'partial', 'reason' => 'unsupported', 'providers' => ['cloudflare' => 'synced', 'aws' => 'excluded']],
        ]);
    });

    it('shows the rules without the exclusions, or without the edge, when those cannot be read', function () {
        configureCloudflare();
        config()->set('shieldon.stages', [TrustedBotRule::class]);
        app()->bind(TrustedBotRule::class, fn () => throw new RuntimeException('no resolver'));
        $this->rules->save(Rule::deny('1.1.1.7', Reason::ManualBan, $this->now));

        $this->actingAs($this->admin)->getJson('/shieldon/api/rules')
            ->assertOk()
            ->assertJsonPath('data.0.edge.state', 'pending');

        Schema::drop('shieldon_edge_entries');

        $this->actingAs($this->admin)->getJson('/shieldon/api/rules')
            ->assertOk()
            ->assertJsonPath('data.0.ip', '1.1.1.7')
            ->assertJsonPath('data.0.edge', null);
    });
});

describe('shieldon:doctor', function () {
    beforeEach(function () {
        config()->set('cache.default', 'file');
        config()->set('queue.default', 'database');
    });

    it('says when no edge is configured', function () {
        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('none configured (shieldon.edge.drivers)')
            ->assertSuccessful();
    });

    it('builds each listed driver, and with --edge asks each for its list', function () {
        configureCloudflare();
        $this->cloudflare->seed(['1.1.1.7']);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Cloudflare, credentials set (--edge asks it for its list)')
            ->expectsOutputToContain('at most 1000 bans per provider')
            ->expectsOutputToContain('Edge sync queue')
            ->expectsOutputToContain('no sync yet: run "php artisan shieldon:edge-sync"')
            ->assertSuccessful();

        $this->artisan('shieldon:doctor', ['--edge' => true])
            ->expectsOutputToContain('Cloudflare answered: 1 entry held')
            ->assertSuccessful();

        $this->cloudflare->seed(['1.1.1.8']);

        $this->artisan('shieldon:doctor', ['--edge' => true])
            ->expectsOutputToContain('Cloudflare answered: 2 entries held')
            ->assertSuccessful();
    });

    it('fails on a malformed never_block, as on any setting that does not fit', function () {
        configureCloudflare();
        config()->set('shieldon.edge.never_block', ['nope']);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('shieldon.edge.never_block: "nope" is not a valid IP address or CIDR range.')
            ->assertFailed();
    });

    it('fails on a driver it cannot build, a provider that refuses, or exclusions it cannot build', function () {
        configureCloudflare(['api_token' => 'wrong-token-that-is-long-enough']);
        config()->set('shieldon.edge.drivers', 'cloudflare,akamai');
        config()->set('shieldon.stages', [TrustedBotRule::class]);
        app()->bind(TrustedBotRule::class, fn () => throw new InvalidEdgeSetting('Every entry of never_block must be an IP address or CIDR range', 'never_block'));
        app()->instance(EdgeHttp::class, new class implements EdgeHttp
        {
            public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
            {
                return FakeCloudflare::error(403, 10000, 'Authentication error');
            }
        });

        $this->artisan('shieldon:doctor', ['--edge' => true])
            ->expectsOutputToContain('"akamai" is not an edge driver')
            ->expectsOutputToContain('Cloudflare answered with HTTP 403')
            ->expectsOutputToContain('Every entry of never_block must be an IP address or CIDR range')
            ->doesntExpectOutputToContain('wrong-token-that-is-long-enough')
            ->assertFailed();
    });

    it('reports the dry run and the last sync of each provider', function () {
        configureCloudflare();
        config()->set('shieldon.edge.drivers', 'cloudflare,aws');
        config()->set('shieldon.edge.dry_run', true);
        config()->set('shieldon.edge.sync_on_change', false);
        $state = app(EdgeStateRepository::class);
        $state->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: []), $this->now);
        $state->record(new EdgeSyncResult('aws', 'AWS WAF', false, error: 'AWS WAF could not be reached.'), $this->now);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('shieldon.edge.dry_run is on')
            // One line each: Laravel 12 matches a line against one expectation only.
            ->expectsOutputToContain('Edge last sync aws 2025-12-06 05:46:40 UTC: AWS WAF could not be reached')
            ->doesntExpectOutputToContain('Edge sync queue')
            ->assertFailed();
    });

    it('warns when the sync state cannot be read', function () {
        configureCloudflare();
        Schema::drop('shieldon_edge_syncs');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('cannot be read, so the panel shows no sync: run "php artisan migrate"')
            ->assertSuccessful();
    });

    it('fails on a providers section it cannot read', function () {
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers', 'nope');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('shieldon.edge.providers must be an array.')
            ->assertFailed();
    });

    it('fails on a drivers setting it cannot read', function () {
        config()->set('shieldon.edge', 'nope');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('shieldon.edge must be an array.')
            ->assertFailed();
    });
});
