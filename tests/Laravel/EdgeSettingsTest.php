<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Settings\EncrypterSecretBox;
use Shieldon\Laravel\Settings\LazySecretBox;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_765_000_000));
    $this->cloudflare = new FakeCloudflare;
    $this->cloudflare->pendingPolls = 0;
    app()->instance(EdgeHttp::class, $this->cloudflare);
    Gate::define('viewShieldon', fn (): bool => true);
    $this->admin = new GenericUser(['id' => 1, 'name' => 'admin']);
    config()->set('shieldon.edge.drivers', '');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * The Cloudflare credentials, as the panel sends them.
 *
 * @return array<string, mixed>
 */
function cloudflareFromPanel(array $extra = []): array
{
    return [
        'edge.providers.cloudflare.api_token' => FakeCloudflare::TOKEN,
        'edge.providers.cloudflare.account_id' => FakeCloudflare::ACCOUNT,
        'edge.providers.cloudflare.list_id' => FakeCloudflare::LIST,
        ...$extra,
    ];
}

/**
 * The stored value of a setting, as the database holds it.
 */
function storedSetting(string $key): ?string
{
    $value = DB::table('shieldon_settings')->where('name', $key)->value('value');

    return is_string($value) ? $value : null;
}

describe('secret boxes', function () {
    it('seals with the encrypter and opens what it sealed', function () {
        $box = app(SecretBox::class);
        $sealed = $box->seal('my-token');

        expect($box)->toBeInstanceOf(EncrypterSecretBox::class)
            ->and($sealed)->not->toContain('my-token')
            ->and($box->open($sealed))->toBe('my-token');
    });

    it('cannot open what another key sealed, and says so without the value', function () {
        $sealed = (new EncrypterSecretBox(new Encrypter(str_repeat('o', 32), 'aes-256-cbc')))->seal('my-token');

        expect(fn () => app(SecretBox::class)->open($sealed))
            ->toThrow(UnreadableSecret::class, 'A stored secret was stored encrypted with another key (was the encryption key, APP_KEY in Laravel, changed?) or altered: enter it again.');
    });

    it('resolves the box only when a secret is sealed or opened, and once', function () {
        $resolved = 0;
        $lazy = new LazySecretBox(function () use (&$resolved): SecretBox {
            $resolved++;

            return app(SecretBox::class);
        });

        expect($resolved)->toBe(0)
            ->and($lazy->open($lazy->seal('x')))->toBe('x')
            ->and($resolved)->toBe(1);
    });

    it('lets the other settings change without an APP_KEY', function () {
        config()->set('app.key', '');
        app()->forgetInstance('encrypter');
        app()->forgetInstance(SecretBox::class);

        app(UpdateSettings::class)(['edge.dry_run' => true]);

        expect(app(SettingsLoader::class)->load()->get('edge.dry_run'))->toBeTrue();
    });
});

describe('settings API', function () {
    it('lists the edge settings, a credential only as set or not', function () {
        config()->set('shieldon.edge.providers.cloudflare.api_token', 'from-config-token');

        $settings = collect($this->actingAs($this->admin)->getJson('/shieldon/api/settings')->assertOk()->json('settings'))->keyBy('key');

        expect($settings['edge.providers.cloudflare.api_token'])->toBe([
            'key' => 'edge.providers.cloudflare.api_token',
            'type' => 'secret',
            'min' => null,
            'max' => null,
            'choices' => [],
            'suggestions' => [],
            'value' => null,
            'default' => null,
            'stored' => false,
            'set' => true,
            'default_set' => true,
        ])
            ->and($settings['edge.drivers']['type'])->toBe('names')
            ->and($settings['edge.drivers']['suggestions'])->toBe(['cloudflare', 'aws', 'google', 'azure'])
            ->and($settings['edge.providers.azure.ipv6']['type'])->toBe('bool')
            ->and($settings['edge.max_entries']['value'])->toBe(1000);
    });

    it('stores a credential encrypted, never sends it back, and builds the provider from it', function () {
        $response = $this->actingAs($this->admin)->putJson('/shieldon/api/settings', [
            'values' => cloudflareFromPanel(['edge.drivers' => ['cloudflare']]),
            'forget' => [],
        ])->assertOk();

        $raw = storedSetting('edge.providers.cloudflare.api_token');

        expect($response->getContent())->not->toContain(FakeCloudflare::TOKEN)
            ->and($raw)->not->toBeNull()->not->toContain(FakeCloudflare::TOKEN)
            ->and(app(SecretBox::class)->open(json_decode((string) $raw, true)))->toBe(FakeCloudflare::TOKEN)
            ->and(Cache::get(SettingsLoader::CACHE_KEY))->not->toContain(FakeCloudflare::TOKEN)
            ->and(collect($response->json('settings'))->firstWhere('key', 'edge.providers.cloudflare.api_token'))
            ->toMatchArray(['value' => null, 'stored' => true, 'set' => true, 'default_set' => false]);

        [$built, $failed] = app(EdgeSetup::class)->providers();

        expect(array_keys($built))->toBe(['cloudflare'])->and($failed)->toBe([]);
    });

    it('clears a credential with null, and brings the configured one back when forgotten', function () {
        config()->set('shieldon.edge.providers.cloudflare.api_token', 'from-config-token');
        app(UpdateSettings::class)(['edge.providers.cloudflare.api_token' => 'from-panel-token']);

        $cleared = $this->actingAs($this->admin)->putJson('/shieldon/api/settings', [
            'values' => ['edge.providers.cloudflare.api_token' => null],
            'forget' => [],
        ])->assertOk();

        expect(collect($cleared->json('settings'))->firstWhere('key', 'edge.providers.cloudflare.api_token'))
            ->toMatchArray(['stored' => true, 'set' => false, 'default_set' => true])
            ->and(storedSetting('edge.providers.cloudflare.api_token'))->toBe('null');

        $forgotten = $this->actingAs($this->admin)->putJson('/shieldon/api/settings', [
            'values' => [],
            'forget' => ['edge.providers.cloudflare.api_token'],
        ])->assertOk();

        expect(collect($forgotten->json('settings'))->firstWhere('key', 'edge.providers.cloudflare.api_token'))
            ->toMatchArray(['stored' => false, 'set' => true]);
    });

    it('refuses to switch on a provider that cannot be built, naming the field', function (array $values, string $key, string $message) {
        $this->actingAs($this->admin)->putJson('/shieldon/api/settings', ['values' => $values, 'forget' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message]);

        expect(app(SettingsRepository::class)->all())->toBe([]);
    })->with([
        'missing field' => [
            ['edge.drivers' => ['cloudflare'], 'edge.providers.cloudflare.account_id' => FakeCloudflare::ACCOUNT],
            'edge.providers.cloudflare.api_token',
            'The Cloudflare edge needs cloudflare_api_token, cloudflare_account_id and cloudflare_list_id.',
        ],
        'malformed field' => [
            cloudflareFromPanel(['edge.drivers' => ['cloudflare'], 'edge.providers.cloudflare.list_id' => 'nope']),
            'edge.providers.cloudflare.list_id',
            'The Cloudflare list id must be 32 hexadecimal characters.',
        ],
        'unknown driver' => [
            ['edge.drivers' => ['cloudflare', 'akamai']],
            'edge.drivers',
            '"akamai" is not an edge driver; use cloudflare, aws, google, azure.',
        ],
        'nothing to build' => [
            ['edge.drivers' => 'cloudflare'],
            'edge.drivers',
            'The Cloudflare edge has no credentials',
        ],
        'google key as a path' => [
            ['edge.providers.google.credentials' => '/etc/passwd'],
            'edge.providers.google.credentials',
            'The Google credentials must be the service account\'s JSON key; a path to the key file can only be set in config/shieldon.php.',
        ],
    ]);

    it('keeps a provider that is off as it is typed, and checks it when it is switched on', function () {
        app(UpdateSettings::class)(['edge.providers.aws.scope' => 'nowhere', 'edge.providers.google.credentials' => null]);

        expect(fn () => app(UpdateSettings::class)([
            'edge.drivers' => 'aws',
            'edge.providers.aws.access_key_id' => 'AKIDEXAMPLE',
            'edge.providers.aws.secret_access_key' => 'secret',
            'edge.providers.aws.region' => 'us-east-1',
            'edge.providers.aws.ipv4_set_name' => 'bans',
            'edge.providers.aws.ipv4_set_id' => 'id',
        ]))->toThrow(InvalidSetting::class, 'aws_scope must be REGIONAL or CLOUDFRONT.');
    });

    it('refuses a stored credential it cannot open when the provider is switched on', function () {
        app(SettingsRepository::class)->put(cloudflareFromPanel(['edge.providers.cloudflare.api_token' => 'sealed-with-another-key']));

        try {
            app(UpdateSettings::class)(['edge.drivers' => 'cloudflare']);
            $this->fail('The change was accepted.');
        } catch (InvalidSetting $e) {
            expect($e->key)->toBe('edge.providers.cloudflare.api_token')
                ->and($e->getMessage())->toStartWith('Setting "edge.providers.cloudflare.api_token" was stored encrypted with another key');
        }
    });

    it('queues a sync when an edge setting changes', function () {
        Bus::fake([SyncEdgeFirewall::class]);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);

        app(UpdateSettings::class)(['edge.max_entries' => 10]);

        Bus::assertDispatchedTimes(SyncEdgeFirewall::class, 1);
    });
});

describe('edge setup from stored settings', function () {
    it('pushes the bans with credentials stored from the panel', function () {
        app(UpdateSettings::class)(cloudflareFromPanel(['edge.drivers' => 'cloudflare', 'edge.sync_on_change' => false]));
        app(BanIp::class)('1.1.1.7');

        $this->artisan('shieldon:edge-sync')->assertSuccessful();

        expect($this->cloudflare->ips())->toBe(['1.1.1.7']);
    });

    it('builds the drivers again when their settings change', function () {
        $setup = app(EdgeSetup::class);
        app(UpdateSettings::class)(cloudflareFromPanel(['edge.drivers' => 'cloudflare']));
        [$first] = $setup->providers();

        expect($setup->providers()[0]['cloudflare'])->toBe($first['cloudflare']);

        app(UpdateSettings::class)(['edge.providers.cloudflare.api_token' => 'another-token-that-is-long-enough']);

        expect($setup->providers()[0]['cloudflare'])->not->toBe($first['cloudflare']);
    });

    it('reports a stored credential it cannot open, without its value', function () {
        config()->set('shieldon.edge.drivers', 'cloudflare');
        app(SettingsRepository::class)->put(cloudflareFromPanel(['edge.providers.cloudflare.api_token' => 'sealed-with-another-key']));

        [$built, $failed] = app(EdgeSetup::class)->providers();

        expect($built)->toBe([])
            ->and($failed['cloudflare'])->toStartWith('Setting "edge.providers.cloudflare.api_token" was stored encrypted with another key')
            ->and($failed['cloudflare'])->not->toContain('sealed-with-another-key');
    });

    it('takes a stored dry run, cap and never_block', function () {
        app(UpdateSettings::class)(['edge.dry_run' => true, 'edge.max_entries' => 5, 'edge.never_block' => ['1.1.1.0/24']]);
        $setup = app(EdgeSetup::class);

        expect($setup->dryRun())->toBeTrue()
            ->and($setup->safety()->exclusion(new EdgeEntry('1.1.1.7'))?->value)->toBe('never_block');
    });
});

describe('panel actions', function () {
    it('tests a provider by reading its list, changing nothing', function () {
        app(UpdateSettings::class)(cloudflareFromPanel());
        $this->cloudflare->seed(['1.1.1.7', '1.1.1.8']);

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/cloudflare')
            ->assertOk()
            ->assertExactJson(['ok' => true, 'provider' => 'Cloudflare', 'held' => 2]);

        expect($this->cloudflare->ips())->toBe(['1.1.1.7', '1.1.1.8']);
    });

    it('answers a failed test with a safe message', function () {
        app(UpdateSettings::class)(cloudflareFromPanel(['edge.providers.cloudflare.api_token' => 'wrong-token-that-is-long-enough']));
        app()->instance(EdgeHttp::class, new class implements EdgeHttp
        {
            public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
            {
                return FakeCloudflare::error(403, 10000, 'Authentication error');
            }
        });

        $response = $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/cloudflare')
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('provider', 'Cloudflare');

        expect($response->json('message'))->toContain('Cloudflare answered with HTTP 403')
            ->and($response->getContent())->not->toContain('wrong-token-that-is-long-enough');
    });

    it('says when a provider has nothing to test', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/cloudflare')
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'The Cloudflare edge has no credentials: set them on the panel\'s Edge firewalls page or in .env (shieldon.edge.providers.cloudflare, docs/3.x/EDGE.md).');
    });

    it('tests only the built-in providers', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/akamai')->assertNotFound();

        expect(fn () => app(EdgeSetup::class)->provider('akamai'))->toThrow(InvalidArgumentException::class, '"akamai" is not an edge driver');
    });

    it('limits how often a provider is tested', function () {
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/google')->assertOk();
        }

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/google')->assertTooManyRequests();
    });

    it('counts tests and syncs apart', function () {
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->admin)->postJson('/shieldon/api/edge/test/google')->assertOk();
        }

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/sync')->assertUnprocessable();
    });

    it('queues a sync now, once, and says when one is queued already', function () {
        Bus::fake([SyncEdgeFirewall::class]);
        app(UpdateSettings::class)(cloudflareFromPanel(['edge.drivers' => 'cloudflare', 'edge.dry_run' => true]));
        Cache::forget(QueueEdgeSync::PENDING);
        Bus::fake([SyncEdgeFirewall::class]);

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/sync')
            ->assertOk()
            ->assertExactJson(['queued' => true, 'dry_run' => true]);

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/sync')
            ->assertOk()
            ->assertExactJson(['queued' => false, 'dry_run' => true]);

        Bus::assertDispatchedTimes(SyncEdgeFirewall::class, 1);
        Bus::assertDispatched(SyncEdgeFirewall::class, fn (SyncEdgeFirewall $job): bool => $job->delay === 0);
    });

    it('runs the sync before answering on the sync connection', function () {
        config()->set('queue.default', 'sync');
        app(UpdateSettings::class)(cloudflareFromPanel(['edge.drivers' => 'cloudflare', 'edge.sync_on_change' => false]));
        app(BanIp::class)('1.1.1.7');

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/sync')->assertOk()->assertJsonPath('queued', true);

        expect($this->cloudflare->ips())->toBe(['1.1.1.7']);
    });

    it('refuses a sync with no edge switched on', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/sync')
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'No edge firewall is switched on.']);
    });

    it('reports a sync it cannot queue', function () {
        config()->set('shieldon.edge.never_block', ['nope']);
        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once();
        app()->instance(ExceptionHandler::class, $handler);

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/sync')
            ->assertStatus(500)
            ->assertExactJson(['message' => 'The sync could not be queued: shieldon.edge.never_block: "nope" is not a valid IP address or CIDR range.']);
    });

    it('shows the trusted proxy preset, read from the configuration only', function () {
        config()->set('shieldon.trusted_proxies.preset', ' Cloudflare ');

        $this->actingAs($this->admin)->getJson('/shieldon/api/edge')->assertOk()->assertJsonPath('trusted_proxy', 'cloudflare');
    });
});

describe('shieldon:doctor', function () {
    beforeEach(function () {
        config()->set('cache.default', 'file');
        Cache::store('file')->flush();
    });

    // The file store outlives the test: leave no settings in it.
    afterEach(function () {
        Cache::store('file')->flush();
    });

    it('says the stored credentials can be opened', function () {
        app(UpdateSettings::class)(['edge.providers.aws.secret_access_key' => 'secret', 'edge.providers.aws.session_token' => null]);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('1 encrypted with APP_KEY and readable')
            ->assertSuccessful();
    });

    it('names the stored credentials APP_KEY no longer opens', function () {
        app(SettingsRepository::class)->put(['edge.providers.azure.client_secret' => 'sealed-with-another-key']);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('cannot be decrypted, so APP_KEY changed since they were stored: edge.providers.azure.client_secret')
            ->doesntExpectOutputToContain('sealed-with-another-key')
            ->assertFailed();
    });
});
