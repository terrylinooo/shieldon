<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Agents\McpEndpoint;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeyException;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\PermissionDenied;
use Shieldon\Laravel\Http\Panel\ApiKeyController;
use Shieldon\Laravel\Storage\AccountStore;
use Shieldon\Laravel\Storage\ApiKeyStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->keys = app(ApiKeys::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])->assertOk();
});

afterEach(function () {
    Carbon::setTestNow();
});

function auditRows(string $event): array
{
    return DB::table('shieldon_audit')->where('event', $event)->get()->map(fn (object $row): array => (array) $row)->all();
}

describe('the API keys screen', function () {
    it('lists the keys, the scopes the account may give and the limits', function () {
        [$key] = $this->keys->create($this->owner, 'deploy', Permissions::of(['rules:view']), 30, ['10.0.0.0/8'], 5);
        // A key whose account was removed behind Accounts' back.
        $ghost = $this->accounts->create('ghost', '', 'ghost long password', Role::Admin);
        $this->keys->create($ghost, 'orphan', Permissions::of(['logs:view']), 30);
        app(AccountStore::class)->delete($ghost->id);

        $response = $this->getJson('/shieldon/api/api-keys')->assertOk();

        expect($response->json('data.1'))->toBe([
            'id' => $key->id,
            'prefix' => $key->prefix(),
            'name' => 'deploy',
            'account' => ['id' => $this->owner->id, 'username' => 'admin', 'name' => 'Ada Admin'],
            'scopes' => ['rules:view'],
            'permissions' => ['rules:view'],
            'allowed_ips' => ['10.0.0.0/8'],
            'rate_limit' => 5,
            'requires_approval' => false,
            'bans_per_hour' => null,
            'expires_at' => '2023-12-14T22:13:20+00:00',
            'expired' => false,
            'last_used_at' => null,
            'last_used_ip' => null,
            'created_at' => '2023-11-14T22:13:20+00:00',
        ])
            ->and($response->json('data.0.name'))->toBe('orphan')
            ->and($response->json('data.0.account'))->toBeNull()
            ->and($response->json('data.0.permissions'))->toBe([])
            ->and($response->json('matrix.0'))->toBe(['resource' => 'dashboard', 'actions' => ['view'], 'owner_only' => false])
            ->and($response->json('matrix.*.resource'))->toBe(['dashboard', 'rules', 'logs', 'edge', 'settings', 'audit', 'system'])
            ->and($response->json('matrix.3.actions'))->toBe(['view', 'create', 'delete', 'sync', 'test'])
            ->and($response->json('limits'))->toBe([
                'default_days' => 90,
                'max_days' => 365,
                'never' => true,
                'default_rate_limit' => 60,
                'max_rate_limit' => 1000,
                'max_allowed_ips' => 50,
                'default_bans_per_hour' => 20,
                'max_bans_per_hour' => 1000,
            ])
            ->and($response->getContent())->not->toContain('secret_hash');
    });

    it('says how to connect an AI agent: the MCP URL, that it is on, and each tool with its scopes', function () {
        $mcp = $this->getJson('/shieldon/api/api-keys')->assertOk()->json('mcp');

        expect($mcp['status'])->toBe('available')
            ->and($mcp['url'])->toBe('http://localhost/shieldon/mcp')
            ->and(array_column($mcp['tools'], 'name'))->toBe(['get_dashboard', 'search_logs', 'list_rules', 'check_ip', 'explain_ip', 'get_edge_status', 'ban_ip', 'unban_ip', 'sync_edge'])
            ->and($mcp['tools'][4])->toBe(['name' => 'explain_ip', 'scopes' => ['rules:view', 'logs:view'], 'writes' => false])
            ->and($mcp['tools'][6])->toBe(['name' => 'ban_ip', 'scopes' => ['rules:create'], 'writes' => true])
            ->and(array_column($mcp['tools'], 'writes'))->toBe([false, false, false, false, false, false, true, true, true]);
    });

    it('says when the MCP server is turned off', function () {
        config()->set('shieldon.mcp.enabled', false);

        $this->getJson('/shieldon/api/api-keys')
            ->assertJsonPath('mcp.status', 'disabled')
            ->assertJsonPath('mcp.url', 'http://localhost/shieldon/mcp');
    });

    it('says when laravel/mcp is not installed', function () {
        app()->bind(McpEndpoint::class, fn (): McpEndpoint => new McpEndpoint(app('config'), app('url'), false));

        $this->getJson('/shieldon/api/api-keys')->assertJsonPath('mcp.status', 'not_installed');

        // Turned off wins: installing the package would not be enough.
        config()->set('shieldon.mcp.enabled', false);
        $this->getJson('/shieldon/api/api-keys')->assertJsonPath('mcp.status', 'disabled');
    });

    it('gives the MCP URL on the host and scheme the panel is reached at', function () {
        $this->getJson('https://waf.example.com/shieldon/api/api-keys')->assertJsonPath('mcp.url', 'https://waf.example.com/shieldon/mcp');
    });

    it('makes a key whose token is shown once and stored only as a hash', function () {
        $response = $this->postJson('/shieldon/api/api-keys', [
            'name' => ' CI deploy ',
            'scopes' => ['rules:view', 'rules:create'],
            'expires_in_days' => 30,
            'allowed_ips' => ['192.0.2.7', '2001:db8::/32', '', '192.0.2.7/32'],
            'rate_limit' => 120,
            'requires_approval' => true,
            'bans_per_hour' => 5,
        ])->assertCreated();

        $token = $response->json('token');
        $row = DB::table('shieldon_api_keys')->first();

        expect($token)->toMatch('/^shd_[a-z0-9]{16}_[A-Za-z0-9]{40}$/')
            ->and($response->json('data.prefix'))->toBe(substr($token, 0, 20))
            ->and($response->json('data.name'))->toBe('CI deploy')
            ->and($response->json('data.allowed_ips'))->toBe(['192.0.2.7', '2001:db8::/32'])
            ->and($response->json('data.expires_at'))->toBe('2023-12-14T22:13:20+00:00')
            ->and($response->json('data.requires_approval'))->toBeTrue()
            ->and($response->json('data.bans_per_hour'))->toBe(5)
            ->and($row->secret_hash)->toBe(hash('sha256', substr($token, 21)))
            ->and(json_encode(DB::table('shieldon_api_keys')->get()))->not->toContain(substr($token, 21))
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain(substr($token, 21));

        $audit = auditRows('api_keys.create')[0];

        expect($audit['actor_name'])->toBe('admin')
            ->and($audit['target'])->toBe(substr($token, 0, 20))
            ->and(json_decode($audit['after'], true))->toBe([
                'name' => 'CI deploy',
                'account' => $this->owner->id,
                'scopes' => ['rules:view', 'rules:create'],
                'expires_at' => '2023-12-14T22:13:20+00:00',
                'allowed_ips' => ['192.0.2.7', '2001:db8::/32'],
                'rate_limit' => 120,
                'requires_approval' => true,
                'bans_per_hour' => 5,
            ]);

        // The list never shows the token again.
        expect($this->getJson('/shieldon/api/api-keys')->getContent())->not->toContain(substr($token, 21));
    });

    it('lasts the default length unless told, and never only for an Owner', function () {
        $this->postJson('/shieldon/api/api-keys', ['name' => 'a', 'scopes' => ['logs:view']])
            ->assertCreated()
            ->assertJsonPath('data.expires_at', '2024-02-12T22:13:20+00:00');
        $this->postJson('/shieldon/api/api-keys', ['name' => 'b', 'scopes' => ['logs:view'], 'never_expires' => true])
            ->assertCreated()
            ->assertJsonPath('data.expires_at', null);

        $this->accounts->create('ops', '', 'ops long password!', Role::Operator);
        $this->postJson('/shieldon/api/auth/logout');
        $this->postJson('/shieldon/api/auth/login', ['username' => 'ops', 'password' => 'ops long password!'])->assertOk();

        $this->getJson('/shieldon/api/api-keys')->assertJsonPath('limits.never', false);
        $this->postJson('/shieldon/api/api-keys', ['name' => 'c', 'scopes' => ['logs:view'], 'never_expires' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expires_in_days' => 'Only Owners']);
    });

    it('refuses scopes the account lacks, and limits out of range', function (array $input, string $field) {
        $this->accounts->create('ops', '', 'ops long password!', Role::Operator);
        $this->postJson('/shieldon/api/auth/logout');
        $this->postJson('/shieldon/api/auth/login', ['username' => 'ops', 'password' => 'ops long password!'])->assertOk();

        $this->postJson('/shieldon/api/api-keys', ['name' => 'key', 'scopes' => ['rules:view'], ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'no name' => [['name' => '   '], 'name'],
        'no scope' => [['scopes' => []], 'scopes'],
        'not held' => [['scopes' => ['audit:view']], 'scopes'],
        'not served' => [['scopes' => ['api_keys:create']], 'scopes'],
        'unknown' => [['scopes' => ['rules:explode']], 'scopes'],
        'too long' => [['expires_in_days' => 366], 'expires_in_days'],
        'too short' => [['expires_in_days' => 0], 'expires_in_days'],
        'rate' => [['rate_limit' => 1001], 'rate_limit'],
        'bans' => [['bans_per_hour' => 1001], 'bans_per_hour'],
        'negative bans' => [['bans_per_hour' => -1], 'bans_per_hour'],
        'address' => [['allowed_ips' => ['10.0.0.0/33']], 'allowed_ips'],
        'addresses' => [['allowed_ips' => array_map(fn (int $i): string => '10.0.0.'.$i, range(1, 51))], 'allowed_ips'],
    ]);

    it('needs a recent confirmation to make a key', function () {
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));

        $this->postJson('/shieldon/api/api-keys', ['name' => 'key', 'scopes' => ['rules:view']])->assertStatus(423);
        expect(DB::table('shieldon_api_keys')->count())->toBe(0);
    });

    it('revokes a key at once and records it', function () {
        [$key, $token] = $this->keys->create($this->owner, 'deploy', Permissions::of(['rules:view']), 30);

        $this->deleteJson('/shieldon/api/api-keys/'.$key->id)->assertNoContent();
        $this->deleteJson('/shieldon/api/api-keys/'.$key->id)->assertNotFound();

        expect($this->keys->authenticate($token, '127.0.0.1')->failure)->toBe('unknown')
            ->and(auditRows('api_keys.delete')[0]['target'])->toBe($key->prefix())
            ->and(json_decode(auditRows('api_keys.delete')[0]['before'], true)['name'])->toBe('deploy');
    });

    it('is held to the permissions api_keys:*', function () {
        $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);
        $this->postJson('/shieldon/api/auth/logout');
        $this->postJson('/shieldon/api/auth/login', ['username' => 'viewer', 'password' => 'viewer long password'])->assertOk();

        $this->getJson('/shieldon/api/api-keys')->assertForbidden();
        $this->postJson('/shieldon/api/api-keys', ['name' => 'key', 'scopes' => ['rules:view']])->assertForbidden();
        $this->deleteJson('/shieldon/api/api-keys/1')->assertForbidden();
    });

    it('is not found in gate mode, where the app keeps its users', function () {
        config()->set('shieldon.panel.auth', 'gate');
        Gate::define('viewShieldon', fn (): bool => true);

        $this->actingAs(new GenericUser(['id' => 1]))->getJson('/shieldon/api/api-keys')->assertNotFound();
    });

    it('refuses a request with no panel account behind it', function () {
        app(ApiKeyController::class)->index(Request::create('/shieldon/api/api-keys'));
    })->throws(PermissionDenied::class);

    it('serves the page of the panel', function () {
        $this->get('/shieldon/api-keys')->assertOk();
    });
});

describe('ApiKeys', function () {
    it('writes the last use at most once a minute, unless the address changes', function () {
        [$key] = $this->keys->create($this->owner, 'k', Permissions::of(['rules:view']), 30);
        $store = app(ApiKeyStore::class);

        $this->keys->touch($key, '192.0.2.1');
        $used = $store->find($key->id);
        Carbon::setTestNow(Carbon::now()->addSeconds(30));
        $this->keys->touch($used, '192.0.2.1');

        expect($store->find($key->id)->lastUsedAt)->toBe(1_700_000_000);

        $this->keys->touch($used, '192.0.2.2');
        expect($store->find($key->id)->lastUsedIp)->toBe('192.0.2.2');

        Carbon::setTestNow(Carbon::now()->addSeconds(60));
        $this->keys->touch($store->find($key->id), '192.0.2.2');
        expect($store->find($key->id)->lastUsedAt)->toBe(1_700_000_090);
    });

    it('tells what a key may do today: its scopes its account still holds, nothing once it cannot be used', function () {
        $admin = $this->accounts->create('boss', '', 'boss long password!', Role::Owner);
        [$cut] = $this->keys->create($admin, 'cut', Permissions::of(['rules:view', 'rules:create', 'audit:view']), 30);
        [$forever] = $this->keys->create($admin, 'forever', Permissions::of(['rules:view']), null);
        $admin = $this->accounts->update($admin, '', Role::Operator);

        expect($this->keys->effective($cut, $admin)->toArray())->toBe(['rules:view', 'rules:create'])
            ->and($this->keys->effective($forever, $admin)->toArray())->toBe([])
            ->and($this->keys->effective($forever, $this->owner)->toArray())->toBe(['rules:view'])
            ->and($this->keys->effective($cut, null)->toArray())->toBe([]);

        Carbon::setTestNow(Carbon::now()->addDays(31));
        expect($this->keys->effective($cut, $admin)->toArray())->toBe([]);
    });

    it('caps the configured lengths and rates', function () {
        config()->set('shieldon.api', ['key_days' => 500, 'max_key_days' => 0, 'rate_limit' => 5000, 'max_rate_limit' => 100, 'bans_per_hour' => 5000]);

        [$key] = $this->keys->create($this->owner, 'k', Permissions::of(['rules:view']), 1, [], null);
        [$own] = $this->keys->create($this->owner, 'own', Permissions::of(['rules:view']), 1, bansPerHour: 0);

        expect($this->keys->defaultBansPerHour())->toBe(1000)
            ->and($this->keys->bansPerHour($key))->toBe(1000)
            ->and($this->keys->bansPerHour($own))->toBe(0)
            ->and($this->keys->defaultDays())->toBe(1)
            ->and($this->keys->maxDays())->toBe(1)
            ->and($this->keys->defaultRateLimit())->toBe(100)
            ->and($this->keys->rateLimit($key))->toBe(100);
    });

    it('names the field at fault', function (string $name, Permissions $scopes, string $field) {
        try {
            $this->keys->create($this->owner, $name, $scopes, 30);
        } catch (ApiKeyException $e) {
            expect($e->field)->toBe($field);

            return;
        }

        $this->fail('No exception.');
    })->with([
        'name' => [str_repeat('n', 101), Permissions::of(['rules:view']), 'name'],
        'scopes' => ['key', Permissions::none(), 'scopes'],
    ]);
});
