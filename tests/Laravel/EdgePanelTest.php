<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Edge\EdgeRangesEditor;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Http\Panel\EdgeBlocklistView;
use Shieldon\Laravel\Http\Panel\EdgeStatus;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Tests\Core\Fakes\FakeAwsWaf;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;

beforeEach(function () {
    // These tests sign in as the app's users, through the viewShieldon gate.
    config()->set('shieldon.panel.auth', 'gate');
    Carbon::setTestNow(Carbon::createFromTimestamp(1_765_000_000));
    app()->instance(EdgeHttp::class, new FakeCloudflare);
    Gate::define('viewShieldon', fn (GenericUser $user): bool => $user->getAuthIdentifier() === 1);
    $this->admin = new GenericUser(['id' => 1, 'name' => 'admin']);
    $this->rules = app(RuleRepository::class);
    $this->now = Carbon::now()->toDateTimeImmutable();
    config()->set('shieldon.edge.drivers', 'cloudflare,aws');
    config()->set('shieldon.edge.providers.cloudflare', [
        'api_token' => FakeCloudflare::TOKEN,
        'account_id' => FakeCloudflare::ACCOUNT,
        'list_id' => FakeCloudflare::LIST,
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('blocklist of a provider', function () {
    beforeEach(function () {
        config()->set('shieldon.edge.max_entries', 3);
        config()->set('shieldon.edge.never_block', ['2.2.2.2']);
        $ban = fn (string $ip, int $ago) => $this->rules->save(Rule::deny($ip, Reason::ManualBan, $this->now->modify("-{$ago} seconds")));
        $ban('1.1.1.1', 0);
        $ban('1.1.1.2', 1);
        $ban('2.2.2.2', 2);
        $ban('1.1.1.3', 3);
        $ban('1.1.1.4', 4);
        $this->rules->save(Rule::allow('3.3.3.3', $this->now));
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, added: 4, held: [
            '1.1.1.1/32', '2.2.2.2/32', '1.1.1.3/32', '1.1.1.4/32', '9.9.9.9/32',
        ]), $this->now);
        $this->list = fn (array $query = []) => $this->actingAs($this->admin)
            ->getJson('/shieldon/api/edge/blocklist/cloudflare?'.http_build_query($query));
    });

    it('lists what the provider held after its last sync, each entry with its ban and what the next sync does', function () {
        $response = ($this->list)()->assertOk();

        expect(array_map(fn (array $item): array => [$item['cidr'], $item['address'], $item['status'], $item['reason'], $item['rule']['ip'] ?? null], $response->json('data')))->toBe([
            ['1.1.1.1/32', '1.1.1.1', 'kept', null, '1.1.1.1'],
            ['1.1.1.3/32', '1.1.1.3', 'kept', null, '1.1.1.3'],
            ['1.1.1.4/32', '1.1.1.4', 'removing', 'over_cap', '1.1.1.4'],
            ['2.2.2.2/32', '2.2.2.2', 'removing', 'never_block', '2.2.2.2'],
            ['9.9.9.9/32', '9.9.9.9', 'removing', 'no_ban', null],
        ])
            ->and($response->json('data.0.rule'))->toBe([
                'ip' => '1.1.1.1',
                'type' => 'deny',
                'reason' => 'manual_ban',
                'created_at' => '2025-12-06T05:46:40+00:00',
                'expires_at' => null,
                'seconds_left' => null,
                'attempts' => 0,
                'last_attempt_at' => null,
            ])
            ->and($response->json('meta'))->toBe([
                'total' => 5,
                'page' => 1,
                'per_page' => 50,
                'last_page' => 1,
                'name' => 'cloudflare',
                'provider' => 'Cloudflare',
                'view' => 'held',
                'counts' => ['held' => 5, 'pending' => 1, 'excluded' => 1, 'removing' => 3],
                'over_cap' => 1,
                'max_entries' => 3,
                'dry_run' => false,
                'sync_on_change' => true,
                'sync_queued' => false,
                'sync' => [
                    'name' => 'cloudflare',
                    'provider' => 'Cloudflare',
                    'synced_at' => '2025-12-06T05:46:40+00:00',
                    'succeeded' => true,
                    'added' => 4,
                    'removed' => 0,
                    'unchanged' => 0,
                    'duplicates' => 0,
                    'excluded' => [],
                    'over_cap' => 0,
                    'held' => 5,
                    'error' => null,
                ],
            ]);
    });

    it('searches and pages through the held entries on the server', function () {
        $response = ($this->list)(['search' => ' 1.1.1 ', 'per_page' => 2, 'page' => 2])->assertOk();

        expect(array_column($response->json('data'), 'cidr'))->toBe(['1.1.1.4/32'])
            ->and($response->json('meta.total'))->toBe(3)
            ->and($response->json('meta.last_page'))->toBe(2);
    });

    it('lists the bans waiting for the next sync and those kept off the provider', function () {
        expect(($this->list)(['view' => 'pending'])->assertOk()->json('data'))->toBe([[
            'cidr' => '1.1.1.2/32',
            'address' => '1.1.1.2',
            'status' => 'pending',
            'reason' => null,
            'rule' => [
                'ip' => '1.1.1.2',
                'type' => 'deny',
                'reason' => 'manual_ban',
                'created_at' => '2025-12-06T05:46:39+00:00',
                'expires_at' => null,
                'seconds_left' => null,
                'attempts' => 0,
                'last_attempt_at' => null,
            ],
        ]])
            ->and(array_map(fn (array $item): array => [$item['cidr'], $item['status'], $item['reason']], ($this->list)(['view' => 'excluded'])->json('data')))->toBe([
                ['2.2.2.2/32', 'excluded', 'never_block'],
            ])
            ->and(($this->list)(['view' => 'pending', 'search' => '2.2'])->json('meta.total'))->toBe(0)
            ->and(($this->list)(['view' => 'excluded', 'search' => '2.2'])->json('meta.total'))->toBe(1);
    });

    it('pages through the bans waiting for the next sync', function () {
        config()->set('shieldon.edge.max_entries', 1000);
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: []), $this->now);

        $response = ($this->list)(['view' => 'pending', 'per_page' => 2, 'page' => 2])->assertOk();

        expect(array_column($response->json('data'), 'address'))->toBe(['1.1.1.3', '1.1.1.4'])
            ->and($response->json('meta.total'))->toBe(4)
            ->and($response->json('meta.counts'))->toBe(['held' => 0, 'pending' => 4, 'excluded' => 1, 'removing' => 0]);
    });

    it('leaves out the bans a stage asked for with an expiry, which no sync pushes', function () {
        config()->set('shieldon.edge.max_entries', 1000);
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['5.5.5.5/32']), $this->now);
        $this->rules->save(Rule::deny('5.5.5.5', Reason::Honeypot, $this->now, $this->now->modify('+1 day')));
        $this->rules->save(Rule::deny('5.5.5.6', Reason::ScanProbe, $this->now, $this->now->modify('+1 day')));
        $this->rules->save(Rule::deny('5.5.5.7', Reason::Honeypot, $this->now));

        $response = ($this->list)(['view' => 'pending'])->assertOk();

        expect(array_column($response->json('data'), 'address'))->toBe(['1.1.1.1', '1.1.1.2', '1.1.1.3', '1.1.1.4', '5.5.5.7'])
            ->and($response->json('meta.counts'))->toBe(['held' => 1, 'pending' => 5, 'excluded' => 1, 'removing' => 1])
            ->and(array_map(fn (array $item): array => [$item['cidr'], $item['status'], $item['reason']], ($this->list)()->json('data')))->toBe([
                ['5.5.5.5/32', 'removing', 'no_ban'],
            ]);
    });

    it('shows a ban the provider cannot hold as kept off it, by its address', function () {
        config()->set('shieldon.edge.providers.aws', [
            'access_key_id' => FakeAwsWaf::KEY,
            'secret_access_key' => FakeAwsWaf::SECRET,
            'region' => 'us-east-1',
            'ipv4_set_name' => 'shieldon-v4',
            'ipv4_set_id' => FakeAwsWaf::V4_ID,
        ]);
        $this->rules->save(Rule::deny('2600:9000::7', Reason::ManualBan, $this->now->modify('+1 second')));

        expect(array_column($this->actingAs($this->admin)->getJson('/shieldon/api/edge/blocklist/aws?view=excluded')->assertOk()->json('data'), 'reason', 'cidr'))->toBe([
            '2600:9000::7' => 'unsupported',
            '2.2.2.2/32' => 'never_block',
        ]);
    });

    it('says when a sync is queued', function () {
        Cache::store()->put(QueueEdgeSync::PENDING, 1, 60);

        expect(($this->list)()->json('meta.sync_queued'))->toBeTrue();
    });

    it('shows a provider never synced, and no queued sync when the cache cannot say', function () {
        $cache = Mockery::mock(CacheFactory::class);
        $cache->shouldReceive('store')->andThrow(new RuntimeException('cache down'));
        $view = new EdgeBlocklistView(app(EdgeSetup::class), app(EdgeStatus::class), app(EdgeStateRepository::class), $this->rules, app(Clock::class), $cache);

        $page = $view->page('aws', 'excluded', '', 1, 50);

        expect($page['meta']['provider'])->toBe('AWS WAF')
            ->and($page['meta']['sync'])->toBeNull()
            ->and($page['meta']['sync_queued'])->toBeFalse()
            ->and($page['meta']['counts']['held'])->toBe(0)
            ->and($view->page('cloudflare', 'held', '%', 1, 50)['data'])->toBe([]);
    });

    it('skips a ban read twice, as a sync does', function () {
        $rule = Rule::deny('1.1.1.1', Reason::ManualBan, $this->now);
        $rules = Mockery::mock(RuleRepository::class);
        $rules->shouldReceive('edgeBans')->with(true, Mockery::any(), null)->andReturn([$rule, $rule]);
        $rules->shouldReceive('edgeBans')->andReturn([]);
        $rules->shouldReceive('find')->andReturn(null);
        app()->instance(RuleRepository::class, $rules);

        $response = ($this->list)()->assertOk();

        expect($response->json('meta.counts'))->toBe(['held' => 5, 'pending' => 0, 'excluded' => 0, 'removing' => 4]);
    });

    it('refuses a view, a search or a page it does not know, and a provider not switched on', function () {
        ($this->list)(['view' => 'all'])->assertUnprocessable()->assertJsonValidationErrors('view');
        ($this->list)(['search' => '%'])->assertUnprocessable()->assertJsonValidationErrors(['search' => 'Search by an address or a part of one']);
        ($this->list)(['per_page' => 101])->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/blocklist/google')->assertNotFound();
        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/blocklist/akamai')->assertNotFound();
    });

    it('is for administrators only', function () {
        $this->getJson('/shieldon/api/edge/blocklist/cloudflare')->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 2]))->postJson('/shieldon/api/edge/blocklist', ['ip' => '1.1.1.9'])->assertForbidden();
    });
});

describe('changes to the blocklist', function () {
    beforeEach(function () {
        Bus::fake([SyncEdgeFirewall::class]);
    });

    it('bans an address for good, which queues a sync', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist', ['ip' => ' 2001:DB8::7 '])
            ->assertCreated()
            ->assertJsonPath('data.ip', '2001:db8::7')
            ->assertJsonPath('data.type', 'deny')
            ->assertJsonPath('data.expires_at', null)
            ->assertJsonPath('sync_on_change', true);

        expect($this->rules->find('2001:db8::7')?->type)->toBe(RuleType::Deny);
        Bus::assertDispatched(SyncEdgeFirewall::class);
    });

    it('refuses a range, an invalid address and one that has a rule already', function () {
        $this->rules->save(Rule::allow('1.1.1.9', $this->now));

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist', ['ip' => '1.1.1.0/24'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ip' => '"1.1.1.0/24" is a range.']);
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist', ['ip' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ip' => '"nope" is not a valid IP address.']);
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist', [])->assertUnprocessable();
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist', ['ip' => '1.1.1.9'])
            ->assertStatus(409)
            ->assertJsonPath('message', '1.1.1.9 already has a rule; change it on the Rules page.');

        Bus::assertNotDispatched(SyncEdgeFirewall::class);
    });

    it('lifts bans, starting their counts over, and says which had none', function () {
        $this->rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::deny('1.1.1.2', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::allow('1.1.1.3', $this->now));

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist/remove', ['addresses' => ['1.1.1.1', '1.1.1.2', '1.1.1.3', '1.1.1.4'], 'keep_ban' => false])
            ->assertOk()
            ->assertExactJson(['lifted' => ['1.1.1.1', '1.1.1.2'], 'missing' => ['1.1.1.3', '1.1.1.4'], 'sync_on_change' => true]);

        expect($this->rules->find('1.1.1.1'))->toBeNull()
            ->and($this->rules->find('1.1.1.3')?->type)->toBe(RuleType::Allow);
        Bus::assertDispatched(SyncEdgeFirewall::class);
    });

    it('keeps bans but adds the addresses to never_block, stored in the database', function () {
        config()->set('shieldon.edge.never_block', ['192.0.2.10']);
        $this->rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $this->now));

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist/remove', ['addresses' => ['1.1.1.1', '2001:db8::7'], 'keep_ban' => true])
            ->assertOk()
            ->assertExactJson(['kept_off' => ['1.1.1.1', '2001:db8::7'], 'never_block' => ['192.0.2.10', '1.1.1.1', '2001:db8::7'], 'sync_on_change' => true]);

        expect($this->rules->find('1.1.1.1')?->type)->toBe(RuleType::Deny)
            ->and(app(SettingsRepository::class)->all())->toBe(['edge.never_block' => ['192.0.2.10', '1.1.1.1', '2001:db8::7']]);
        Bus::assertDispatched(SyncEdgeFirewall::class);
    });

    it('says when never_block cannot take the addresses', function () {
        // A list as long as a setting may hold.
        config()->set('shieldon.edge.never_block', array_map(fn (int $i): string => long2ip(0x0A000000 + $i), range(1, 10_000)));

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist/remove', ['addresses' => ['1.1.1.1'], 'keep_ban' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['edge.never_block' => 'must be a list of strings']);
        Bus::assertNotDispatched(SyncEdgeFirewall::class);
    });

    it('refuses what it cannot remove', function (array $body, string $field) {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/blocklist/remove', $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'no address' => [['addresses' => [], 'keep_ban' => false], 'addresses'],
        'no choice' => [['addresses' => ['1.1.1.1']], 'keep_ban'],
        'a range' => [['addresses' => ['1.1.1.1', '1.1.1.0/24'], 'keep_ban' => false], 'addresses.1'],
        'twice' => [['addresses' => ['1.1.1.1', '1.1.1.1'], 'keep_ban' => false], 'addresses.0'],
        'too many' => [['addresses' => array_map(fn (int $i): string => '10.0.0.'.$i, range(0, 100)), 'keep_ban' => false], 'addresses'],
    ]);
});

describe('edge network ranges', function () {
    beforeEach(function () {
        Carbon::setTestNow(Carbon::create(2026, 12, 20));
        $this->shipped = EdgeRanges::shipped(TrustedEdge::Cloudflare);
    });

    it('lists each edge network, its source and its ranges counted, and which the presets trust', function () {
        config()->set('shieldon.trusted_proxies.preset', 'Cloudflare');
        DB::table('shieldon_files')->insert(['name' => 'edge-ranges.aws', 'type' => 'application/json', 'content' => '{', 'updated_at' => 0]);

        $edges = $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges')
            ->assertOk()
            ->assertJsonPath('preset', 'cloudflare')
            ->json('edges');
        $v4 = count(array_filter($this->shipped->ranges, fn (string $range): bool => ! str_contains($range, ':')));

        expect(array_column($edges, 'edge'))->toBe(['cloudflare', 'aws', 'google', 'azure'])
            ->and($edges[0])->toBe([
                'edge' => 'cloudflare',
                'label' => 'Cloudflare',
                'active' => true,
                'refreshed' => false,
                'edited' => null,
                'updated' => $this->shipped->updated,
                'source' => 'https://api.cloudflare.com/client/v4/ips',
                'problem' => null,
                'ipv4' => $v4,
                'ipv6' => count($this->shipped->ranges) - $v4,
                'refreshable' => true,
                'published' => 'https://api.cloudflare.com/client/v4/ips',
            ])
            ->and($edges[1]['active'])->toBeFalse()
            ->and($edges[1]['problem'])->toContain('could not be used')
            ->and($edges[2]['refreshable'])->toBeFalse()
            ->and($edges[2]['published'])->toBeNull()
            ->and($edges[3]['refreshable'])->toBeFalse()
            ->and($edges[3]['published'])->toBe(EdgeRanges::AZURE_DOWNLOAD);
    });

    it('trusts no preset when none, or an unknown one, is set', function (?string $preset) {
        config()->set('shieldon.trusted_proxies.preset', $preset);

        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges')->assertOk()->assertJsonPath('preset', null);
    })->with(['none' => [null], 'blank' => [' '], 'unknown' => ['akamai']]);

    it('searches and pages through the ranges of an edge', function () {
        $response = $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/cloudflare?search=%202400:CB00&per_page=1')->assertOk();

        expect($response->json('data'))->toBe(['2400:cb00::/32'])
            ->and($response->json('meta.total'))->toBe(1)
            ->and($response->json('meta.edge.edge'))->toBe('cloudflare');

        $all = $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/cloudflare?per_page=2&page=2')->assertOk();

        expect($all->json('data'))->toBe(array_slice($this->shipped->ranges, 2, 2))
            ->and($all->json('meta.total'))->toBe(count($this->shipped->ranges));

        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/cloudflare?per_page=201')->assertUnprocessable();
        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/akamai')->assertNotFound();
    });

    it('says whether an address is inside the ranges of an edge', function () {
        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/cloudflare/check?ip=173.245.48.9')
            ->assertOk()
            ->assertExactJson(['ip' => '173.245.48.9', 'inside' => true, 'range' => '173.245.48.0/20']);
        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/cloudflare/check?ip=8.8.8.8')
            ->assertOk()
            ->assertExactJson(['ip' => '8.8.8.8', 'inside' => false, 'range' => null]);
        $this->actingAs($this->admin)->getJson('/shieldon/api/edge/ranges/cloudflare/check?ip=nope')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ip' => '"nope" is not a valid IP address.']);
    });

    it('adds ranges by hand to the copy every server reads, marked as edited', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['45.60.0.0/16', '45.60.0.0/16', '173.245.48.0/20']])
            ->assertOk()
            ->assertJsonPath('added', 1)
            ->assertJsonPath('edge.refreshed', true)
            ->assertJsonPath('edge.edited', '2026-12-20')
            ->assertJsonPath('edge.updated', $this->shipped->updated);

        expect(app(EdgeRangesStore::class)->ranges(TrustedEdge::Cloudflare)->ranges)->toContain('45.60.0.0/16');

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['45.60.1.9/16']])
            ->assertOk()
            ->assertJsonPath('added', 0);
    });

    it('refuses a range no edge connects from, or too wide', function (string $range, string $message) {
        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => [$range]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ranges' => $message]);

        expect(DB::table('shieldon_files')->count())->toBe(0);
    })->with([
        'everything' => ['0.0.0.0/0', 'is wider than any Cloudflare range'],
        'private' => ['10.0.0.0/16', 'is a private or special-purpose range'],
        'not a range' => ['nope', 'is not a valid IP address or CIDR range'],
    ]);

    it('removes ranges, keeping at least one', function () {
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['173.245.48.0/20', '8.8.8.0/24']])
            ->assertOk()
            ->assertJsonPath('removed', 1)
            ->assertJsonPath('edge.edited', '2026-12-20');

        expect(app(EdgeRangesStore::class)->ranges(TrustedEdge::Cloudflare)->ranges)->not->toContain('173.245.48.0/20');

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['8.8.8.0/24']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ranges' => 'None of these ranges is in the Cloudflare list.']);
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/edge/ranges/google', ['ranges' => EdgeRanges::shipped(TrustedEdge::Google)->ranges])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ranges' => 'At least one Google Cloud Load Balancing range must stay']);
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['nope']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ranges');
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ranges');
    });

    it('goes back to the ranges Shieldon ships', function () {
        app(EdgeRangesStore::class)->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-19', 'x', '2026-12-19');

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/aws/reset')
            ->assertOk()
            ->assertJsonPath('edge.refreshed', false)
            ->assertJsonPath('edge.edited', null);

        expect(DB::table('shieldon_files')->count())->toBe(0);
    });

    it('refreshes the ranges from the list the provider publishes, edits included', function () {
        app(EdgeRangesStore::class)->put(TrustedEdge::Cloudflare, ['45.60.0.0/16'], '2026-12-19', 'x', '2026-12-19');
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32']], 'success' => true])]);

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/cloudflare/refresh')
            ->assertOk()
            ->assertJsonPath('edge.refreshed', true)
            ->assertJsonPath('edge.edited', null)
            ->assertJsonPath('edge.updated', '2026-12-20')
            ->assertJsonPath('edge.ipv4', 1)
            ->assertJsonPath('edge.ipv6', 1);
    });

    it('says why an edge cannot be refreshed from the panel', function (string $edge, string $message) {
        $this->actingAs($this->admin)->postJson("/shieldon/api/edge/ranges/{$edge}/refresh")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ranges' => $message]);
    })->with([
        'Google' => ['google', 'Google publishes no list'],
        'Azure' => ['azure', 'pass it to php artisan shieldon:edge-ranges azure --file'],
    ]);

    it('answers 502 and reports it when the provider or the database fails', function () {
        $handler = Mockery::mock(ExceptionHandler::class)->shouldIgnoreMissing();
        $handler->shouldReceive('report')->twice();
        app()->instance(ExceptionHandler::class, $handler);
        Http::fake(['*' => Http::response('down', 503)]);

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/cloudflare/refresh')
            ->assertStatus(502)
            ->assertJsonPath('message', 'https://api.cloudflare.com/client/v4/ips answered with HTTP 503.');

        Schema::drop('shieldon_files');

        $this->actingAs($this->admin)->postJson('/shieldon/api/edge/ranges/cloudflare/reset')
            ->assertStatus(502)
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'could not be deleted from the files table'));
    });
});

it('reads a list the provider publishes from a file', function () {
    $file = tempnam(sys_get_temp_dir(), 'azure');
    file_put_contents($file, json_encode(['values' => [['name' => 'AzureFrontDoor.Backend', 'properties' => ['addressPrefixes' => ['13.73.248.8/29']]]]]));

    try {
        expect(app(EdgeRangesEditor::class)->published(TrustedEdge::Azure, $file))->toBe([['13.73.248.8/29'], EdgeRanges::AZURE_DOWNLOAD]);
    } finally {
        unlink($file);
    }
});
