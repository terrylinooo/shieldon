<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Http\Api\KeyController;
use Shieldon\Laravel\Http\Api\OpenApi;
use Shieldon\Laravel\Http\Middleware\ApiResponses;
use Shieldon\Laravel\Http\Middleware\AuthenticateApiKey;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Shieldon\Laravel\ShieldonServiceProvider;
use Shieldon\Laravel\Storage\AccountStore;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Laravel\Fixtures\JsonSchemaSubset;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->keys = app(ApiKeys::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    [$this->key, $this->token] = $this->keys->create($this->owner, 'ci', Permissions::of(['rules:view', 'rules:create', 'rules:delete', 'logs:view']), 90);
});

afterEach(function () {
    Carbon::setTestNow();
});

function api(string $token): array
{
    return ['Authorization' => 'Bearer '.$token];
}

describe('signing in with a key', function () {
    it('refuses a request without a key, in the API\'s error shape', function () {
        $this->get('/shieldon/api/v1/rules')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => ['code' => 'unauthenticated', 'message' => 'A valid API key is needed: "Authorization: Bearer shd_...".']]);
    });

    it('records a refused key only when the key exists, never why in the answer', function () {
        $wrong = substr($this->token, 0, -1).(str_ends_with($this->token, 'a') ? 'b' : 'a');

        $this->getJson('/shieldon/api/v1/rules', api('shd_nope'))->assertUnauthorized();
        $this->getJson('/shieldon/api/v1/rules', api('shd_aaaaaaaaaaaaaaaa_'.str_repeat('A', 40)))->assertUnauthorized();
        $this->getJson('/shieldon/api/v1/rules', api($wrong))->assertUnauthorized()->assertJsonMissingPath('error.reason');

        $rows = DB::table('shieldon_audit')->where('event', 'api_keys.refused')->get();

        expect($rows)->toHaveCount(1)
            ->and($rows[0]->actor_type)->toBe('guest')
            ->and($rows[0]->target)->toBe($this->key->prefix())
            ->and(json_decode($rows[0]->after, true))->toBe(['reason' => 'wrong_secret']);
    });

    it('refuses an expired key, a key from another address, a key whose account is gone and a key that never expires once its account is no longer an Owner', function () {
        [, $fenced] = $this->keys->create($this->owner, 'fenced', Permissions::of(['rules:view']), 30, ['10.0.0.0/8']);

        $this->getJson('/shieldon/api/v1/rules', api($fenced))->assertUnauthorized();
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->getJson('/shieldon/api/v1/rules', api($fenced))->assertOk();

        Carbon::setTestNow(Carbon::now()->addDays(90));
        $this->getJson('/shieldon/api/v1/rules', api($this->token))->assertUnauthorized();

        // A key left by an account removed behind Accounts' back.
        $other = $this->accounts->create('other', '', 'other long password', Role::Owner);
        [, $orphan] = $this->keys->create($other, 'orphan', Permissions::of(['rules:view']), 30);
        app(AccountStore::class)->delete($other->id);
        $this->getJson('/shieldon/api/v1/rules', api($orphan))->assertUnauthorized();

        $demoted = $this->accounts->create('demoted', '', 'demoted long password', Role::Owner);
        [, $forever] = $this->keys->create($demoted, 'forever', Permissions::of(['rules:view']), null);
        $this->getJson('/shieldon/api/v1/rules', api($forever))->assertOk();
        $this->accounts->update($demoted, '', Role::Admin);
        $this->getJson('/shieldon/api/v1/rules', api($forever))->assertUnauthorized();

        expect(DB::table('shieldon_audit')->where('event', 'api_keys.refused')->pluck('after')->map(fn ($after) => json_decode($after, true)['reason'])->all())
            ->toBe(['address_not_allowed', 'expired', 'account_deleted', 'never_expires_not_owner']);
    });

    it('revokes an account\'s keys with it, so a later account given its id cannot use them', function () {
        $other = $this->accounts->create('other', '', 'other long password', Role::Owner);
        [$key, $token] = $this->keys->create($other, 'leaver', Permissions::of(['rules:view']), 30);

        expect($this->accounts->delete($other))->toEqual([$key])
            ->and(DB::table('shieldon_api_keys')->where('user_id', $other->id)->count())->toBe(0);

        // As MySQL 5.7 may after a restart: the next account gets the same id.
        $next = $this->accounts->create('next', '', 'next long password!', Role::Owner);
        DB::table('shieldon_users')->where('id', $next->id)->update(['id' => $other->id]);

        $this->getJson('/shieldon/api/v1/rules', api($token))->assertUnauthorized();
        expect($this->keys->authenticate($token, '127.0.0.1')->failure)->toBe('unknown');
    });

    it('turns an address away after too many refused keys', function () {
        for ($i = 0; $i < AuthenticateApiKey::FAILURES; $i++) {
            $this->getJson('/shieldon/api/v1/rules', api('shd_bad'))->assertUnauthorized();
        }

        $this->getJson('/shieldon/api/v1/rules', api($this->token))
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'throttled')
            ->assertJsonPath('error.retry_after', 60);
    });

    it('holds a key to its rate limit', function () {
        [, $slow] = $this->keys->create($this->owner, 'slow', Permissions::of(['rules:view']), 30, [], 2);

        $this->getJson('/shieldon/api/v1/rules', api($slow))->assertOk()->assertHeader('X-RateLimit-Limit', '2')->assertHeader('X-RateLimit-Remaining', '1');
        $this->getJson('/shieldon/api/v1/rules', api($slow))->assertOk()->assertHeader('X-RateLimit-Remaining', '0');
        $this->getJson('/shieldon/api/v1/rules', api($slow))
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertJsonPath('error.code', 'throttled');
    });

    it('is stateless: no session, no cookie, no CSRF token', function () {
        $response = $this->post('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny'], api($this->token))->assertCreated();
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'shieldon.api.v1.'));

        expect($response->headers->getCookies())->toBe([])
            ->and($routes)->toHaveCount(19)
            ->and($routes->contains(fn ($route) => in_array('web', $route->gatherMiddleware(), true)))->toBeFalse();
    });

    it('notes when and where a key was last used', function () {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])->getJson('/shieldon/api/v1/key', api($this->token))->assertOk();

        $row = DB::table('shieldon_api_keys')->first();

        expect((int) $row->last_used_at)->toBe(1_700_000_000)->and($row->last_used_ip)->toBe('198.51.100.4');
    });

    it('is not found in gate mode', function () {
        config()->set('shieldon.panel.auth', 'gate');

        $this->getJson('/shieldon/api/v1/key', api($this->token))->assertNotFound()->assertJsonPath('error.code', 'not_found');
    });
});

describe('what a key may do', function () {
    it('tells a key what it holds', function () {
        $this->getJson('/shieldon/api/v1/key', api($this->token))
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $this->key->keyId,
                'name' => 'ci',
                'account' => ['id' => $this->owner->id, 'username' => 'admin'],
                'scopes' => ['rules:view', 'rules:create', 'rules:delete', 'logs:view'],
                'permissions' => ['rules:view', 'rules:create', 'rules:delete', 'logs:view'],
                'allowed_ips' => [],
                'rate_limit' => 60,
                'requires_approval' => false,
                'bans_per_hour' => 20,
                'expires_at' => '2024-02-12T22:13:20+00:00',
                'created_at' => '2023-11-14T22:13:20+00:00',
            ]]);
    });

    it('refuses what the key was not given', function () {
        $this->getJson('/shieldon/api/v1/audit', api($this->token))
            ->assertForbidden()
            ->assertExactJson(['error' => ['code' => 'forbidden', 'message' => 'You do not have permission to do this.', 'permission' => 'audit:view']]);
    });

    it('only reads with a key whose writes need approval, and says so when it writes', function () {
        [, $token] = $this->keys->create($this->owner, 'careful', Permissions::of(['rules:view', 'rules:create']), 30, requiresApproval: true);

        $this->getJson('/shieldon/api/v1/rules', api($token))->assertOk();
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny'], api($token))
            ->assertForbidden()
            ->assertExactJson(['error' => [
                'code' => 'forbidden',
                'message' => "This key's writes need a person's approval, so on the REST API it only reads: make the change through the MCP server, or use a key without approval.",
                'permission' => 'rules:create',
                'approval_required' => true,
            ]]);
        $this->getJson('/shieldon/api/v1/audit', api($token))
            ->assertForbidden()
            ->assertExactJson(['error' => ['code' => 'forbidden', 'message' => 'You do not have permission to do this.', 'permission' => 'audit:view']]);

        expect(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull();
    });

    it('loses a scope as soon as its account does', function () {
        $this->accounts->update($this->owner, 'Ada', Role::Owner);
        $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Owner);
        [, $token] = $this->keys->create($viewer, 'v', Permissions::of(['rules:view', 'rules:create']), 30);
        $this->accounts->update($viewer, 'Vic', Role::Viewer);

        $this->getJson('/shieldon/api/v1/rules', api($token))->assertOk();
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny'], api($token))->assertForbidden();
        $this->getJson('/shieldon/api/v1/key', api($token))->assertJsonPath('data.permissions', ['rules:view']);
    });

    it('does nothing while its account must set up a second factor', function () {
        app(TwoFactorPolicy::class)->put([Role::Owner], Carbon::now()->getTimestamp());

        $this->getJson('/shieldon/api/v1/rules', api($this->token))->assertForbidden();
        $this->getJson('/shieldon/api/v1/key', api($this->token))->assertOk()->assertJsonPath('data.permissions', []);
    });
});

describe('the endpoints', function () {
    it('changes rules through the same actions, recorded under the key', function () {
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny', 'seconds' => 600], api($this->token))
            ->assertCreated()
            ->assertJsonPath('data.ip', '1.2.3.4');
        $this->getJson('/shieldon/api/v1/rules', api($this->token))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/shieldon/api/v1/rules/1.2.3.4', api($this->token))->assertOk()->assertJsonPath('data.type', 'deny');
        $this->deleteJson('/shieldon/api/v1/rules/1.2.3.4', [], api($this->token))->assertNoContent();

        expect(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull();

        $rows = DB::table('shieldon_audit')->whereIn('event', ['rules.create', 'rules.delete'])->orderBy('id')->get();

        expect($rows->pluck('event')->all())->toBe(['rules.create', 'rules.delete'])
            ->and($rows[0]->actor_type)->toBe('api_key')
            ->and($rows[0]->actor_id)->toBe($this->key->keyId)
            ->and($rows[0]->actor_name)->toBe('ci (admin)')
            ->and($rows[0]->target)->toBe('1.2.3.4');
    });

    it('holds a key\'s bans to the hard limits, which a person\'s are not', function () {
        [, $token] = $this->keys->create($this->owner, 'edge', Permissions::of(['rules:create', 'rules:update', 'edge:create']), 30, bansPerHour: 1);

        $this->postJson('/shieldon/api/v1/rules', ['ip' => '10.0.0.1', 'type' => 'deny'], api($token))
            ->assertUnprocessable()
            ->assertExactJson(['error' => [
                'code' => 'invalid',
                'message' => '10.0.0.1 is in a private or reserved range, which a key may never ban.',
                'fields' => ['ip' => ['10.0.0.1 is in a private or reserved range, which a key may never ban.']],
                'refusal' => 'reserved',
            ]]);
        $this->postJson('/shieldon/api/v1/edge/blocklist', ['ip' => '192.168.0.1'], api($token))->assertUnprocessable()->assertJsonPath('error.refusal', 'reserved');
        // An allow may still be stored, and a ban may not replace it.
        $this->putJson('/shieldon/api/v1/rules/1.2.3.4', ['type' => 'allow'], api($token))->assertOk();
        $this->putJson('/shieldon/api/v1/rules/1.2.3.4', ['type' => 'deny'], api($token))->assertUnprocessable()->assertJsonPath('error.refusal', 'allowed');

        $this->postJson('/shieldon/api/v1/edge/blocklist', ['ip' => '5.6.7.8'], api($token))->assertCreated();
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '5.6.7.9', 'type' => 'deny'], api($token))
            ->assertStatus(429)
            ->assertHeader('Retry-After', '3600')
            ->assertJsonPath('error.refusal', 'limit')
            ->assertJsonPath('error.retry_after', 3600);

        expect(DB::table('shieldon_audit')->where('event', 'rules.ban_refused')->pluck('target')->all())->toBe(['10.0.0.1', '192.168.0.1', '1.2.3.4', '5.6.7.9']);

        // A person in the panel bans what they choose.
        $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])->assertOk();
        $this->postJson('/shieldon/api/rules', ['ip' => '10.0.0.1', 'type' => 'deny'])->assertCreated();
    });

    it('answers a refused input, a conflict and a missing rule in one shape', function () {
        $this->postJson('/shieldon/api/v1/rules', ['ip' => 'nope', 'type' => 'deny'], api($this->token))
            ->assertUnprocessable()
            ->assertExactJson(['error' => ['code' => 'invalid', 'message' => '"nope" is not a valid IP address.', 'fields' => ['ip' => ['"nope" is not a valid IP address.']]]]);

        $this->postJson('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny'], api($this->token))->assertCreated();
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny'], api($this->token))
            ->assertStatus(409)
            ->assertExactJson(['error' => ['code' => 'conflict', 'message' => '1.2.3.4 already has a rule.']]);

        $this->getJson('/shieldon/api/v1/rules/192.0.2.9', api($this->token))->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->get('/shieldon/api/v1/nothing/here', api($this->token))
            ->assertNotFound()
            ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'There is no such endpoint; see openapi.json.']]);
    });

    it('answers a wrong method on a real path with 405 and the methods it takes', function () {
        $this->getJson('/shieldon/api/v1/edge/sync', api($this->token))
            ->assertStatus(405)
            ->assertHeader('Allow', 'POST')
            ->assertExactJson(['error' => ['code' => 'method_not_allowed', 'message' => 'This endpoint takes POST.']]);
        $this->patchJson('/shieldon/api/v1/rules/1.2.3.4', [], api($this->token))
            ->assertStatus(405)
            ->assertHeader('Allow', 'GET, PUT, DELETE');
    });

    it('reads the logs, the dashboard, the edge, the settings and the audit log with the scopes for them', function () {
        [, $token] = $this->keys->create($this->owner, 'all', $this->keys->scopes(), 30);

        $this->getJson('/shieldon/api/v1/logs', api($token))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/shieldon/api/v1/dashboard', api($token))->assertOk()->assertJsonStructure(['stats', 'status']);
        $this->getJson('/shieldon/api/v1/edge', api($token))->assertOk()->assertJsonStructure(['drivers', 'syncs']);
        $this->postJson('/shieldon/api/v1/edge/sync', [], api($token))->assertUnprocessable()->assertJsonPath('error.message', 'No edge firewall is switched on.');
        $this->getJson('/shieldon/api/v1/settings', api($token))->assertOk()->assertJsonStructure(['settings']);
        $this->getJson('/shieldon/api/v1/audit', api($token))->assertOk()->assertJsonPath('meta.total', 0);
    });

    it('serves its OpenAPI document with the site\'s URL, the one committed in docs', function () {
        $response = $this->getJson('/shieldon/api/v1/openapi.json', api($this->token))->assertOk();

        expect($response->json('openapi'))->toBe('3.1.0')
            ->and($response->json('servers'))->toBe([['url' => 'http://localhost/shieldon/api/v1']])
            ->and($response->json('paths./rules.post.x-shieldon-permission'))->toBe('rules:create');

        $committed = __DIR__.'/../../docs/3.x/openapi.json';
        $document = json_encode(OpenApi::document(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";

        // After changing the API, write it again (docs/3.x/api.md):
        // php -r 'require "vendor/autoload.php"; echo json_encode(Shieldon\Laravel\Http\Api\OpenApi::document(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";' > docs/3.x/openapi.json
        expect(file_get_contents($committed))->toBe($document);
    });

    it('can be switched off', function () {
        config()->set('shieldon.api.enabled', false);
        $router = new Router(app('events'), app());
        (new ShieldonServiceProvider(app()))->boot($router);
        $router->getRoutes()->refreshNameLookups();

        expect($router->getRoutes()->getByName('shieldon.api.v1.key'))->toBeNull()
            ->and($router->getRoutes()->getByName('shieldon.panel.api.api-keys.index'))->not->toBeNull();
    });
});

describe('the document\'s examples', function () {
    beforeEach(function () {
        app()->instance(EdgeHttp::class, new FakeCloudflare);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        Bus::fake([SyncEdgeFirewall::class]);
        $this->document = OpenApi::document();
        $this->schema = new JsonSchemaSubset($this->document);
    });

    it('have the shape of what each endpoint answers', function () {
        [, $token] = $this->keys->create($this->owner, 'deploy-bot', Permissions::of(ApiKeys::SCOPES), 30);
        $now = Carbon::now()->toDateTimeImmutable();
        $rules = app(RuleRepository::class);
        // Public addresses: a key may not ban documentation ones.
        $rules->save(Rule::allow('9.9.9.1', $now->modify('-3 hours')));
        $rules->save(Rule::temporaryDeny('9.9.9.2', Reason::MinutelyLimit, $now->modify('-1 hour'), $now->modify('+1 hour')));
        $rules->save(Rule::deny('9.9.9.3', Reason::ManualBan, $now->modify('-1 minute')));
        app(LogRepository::class)->append(new LogEntry('9.9.9.2', Action::Challenge, Reason::MinutelyLimit, $now, null, 'GET', '/search', 'Mozilla/5.0'));
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, added: 1, excluded: ['never_block' => 1], held: ['9.9.9.3/32', '9.9.9.9/32']), $now);
        $api = api($token);

        // The writes first, so the audit log has entries to list.
        $answers = [
            'createRule' => $this->postJson('/shieldon/api/v1/rules', ['ip' => '9.9.9.4', 'type' => 'deny', 'seconds' => 86400], $api),
            'putRule' => $this->putJson('/shieldon/api/v1/rules/9.9.9.4', ['type' => 'deny', 'seconds' => null], $api),
            'banOnEdge' => $this->postJson('/shieldon/api/v1/edge/blocklist', ['ip' => '9.9.9.5'], $api),
            // Each kind of answer of the endpoints that have two, by the example's name.
            'removeFromEdge:lifted' => $this->postJson('/shieldon/api/v1/edge/blocklist/remove', ['addresses' => ['9.9.9.5', '9.9.9.6'], 'keep_ban' => false], $api),
            'removeFromEdge:kept_off' => $this->postJson('/shieldon/api/v1/edge/blocklist/remove', ['addresses' => ['9.9.9.7'], 'keep_ban' => true], $api),
            'syncEdge' => $this->postJson('/shieldon/api/v1/edge/sync', [], $api),
            'testEdge:ok' => $this->postJson('/shieldon/api/v1/edge/test/cloudflare', [], $api),
            // Azure has no settings: it cannot be built.
            'testEdge:failed' => $this->postJson('/shieldon/api/v1/edge/test/azure', [], $api),
            'getKey' => $this->getJson('/shieldon/api/v1/key', $api),
            'getOpenApi' => $this->getJson('/shieldon/api/v1/openapi.json', $api),
            'getDashboard' => $this->getJson('/shieldon/api/v1/dashboard', $api),
            'listRules' => $this->getJson('/shieldon/api/v1/rules', $api),
            'getRule' => $this->getJson('/shieldon/api/v1/rules/9.9.9.3', $api),
            'listLogs' => $this->getJson('/shieldon/api/v1/logs', $api),
            'getEdge' => $this->getJson('/shieldon/api/v1/edge', $api),
            'getBlocklist' => $this->getJson('/shieldon/api/v1/edge/blocklist/cloudflare', $api),
            'getSettings' => $this->getJson('/shieldon/api/v1/settings', $api),
            'listAudit' => $this->getJson('/shieldon/api/v1/audit', $api),
            'getSystem' => $this->getJson('/shieldon/api/v1/system', $api),
        ];
        $checked = [];

        foreach ($this->document['paths'] as $item) {
            foreach ($item as $method => $operation) {
                foreach ($method === 'parameters' ? [] : $operation['responses'] as $status => $response) {
                    $json = $response['content']['application/json'] ?? null;

                    if (! str_starts_with((string) $status, '2') || $json === null) {
                        continue;
                    }

                    $examples = isset($json['examples'])
                        ? array_map(fn (array $named): array => $named['value'], $json['examples'])
                        : ['' => $json['example']];

                    foreach ($examples as $name => $example) {
                        $id = $operation['operationId'].($name === '' ? '' : ':'.$name);
                        $answer = $answers[$id] ?? null;
                        expect($answer)->not->toBeNull("{$id} is not called");
                        $answer->assertStatus((int) $status);
                        $body = $answer->json();

                        // The answer fits the schema, and has the example's keys.
                        expect($this->schema->errors($body, $json['schema']))->toBe([], $id)
                            ->and($this->schema->shapeErrors($body, $example, $json['schema']))->toBe([], $id);
                        $checked[] = $id;
                    }
                }
            }
        }

        expect($checked)->toEqualCanonicalizing(array_keys($answers))
            // The lists were not empty, so their items were compared.
            ->and($answers['listRules']->json('data.0.edge.state'))->toBe('pending')
            ->and($answers['listLogs']->json('meta.total'))->toBe(1)
            ->and($answers['listAudit']->json('meta.total'))->toBeGreaterThan(1)
            ->and($answers['getBlocklist']->json('data'))->toHaveCount(2)
            ->and($answers['getEdge']->json('syncs'))->toHaveCount(1)
            ->and($answers['testEdge:failed']->json('ok'))->toBeFalse()
            ->and($answers['removeFromEdge:kept_off']->json('kept_off'))->toBe(['9.9.9.7']);
    });

    it('give each shared error as the API answers it', function () {
        $errors = array_map(fn (array $response): array => $response['content']['application/json'], $this->document['components']['responses']);
        $api = api($this->token);
        app(RuleRepository::class)->save(Rule::deny('203.0.113.7', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));

        $this->getJson('/shieldon/api/v1/rules')->assertExactJson($errors['Unauthenticated']['example']);
        $this->getJson('/shieldon/api/v1/audit', $api)->assertExactJson($errors['Forbidden']['example']);
        $this->getJson('/shieldon/api/v1/rules/192.0.2.9', $api)->assertExactJson($errors['NotFound']['example']);
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '203.0.113.7', 'type' => 'deny'], $api)->assertExactJson($errors['Conflict']['example']);
        $this->postJson('/shieldon/api/v1/rules', ['ip' => '203.0.113.7', 'type' => 'block', 'seconds' => 0], $api)->assertExactJson($errors['Invalid']['example']);

        // The wait differs: the shape is the example's.
        [, $slow] = $this->keys->create($this->owner, 'slow', Permissions::of(['rules:view']), 30, [], 1);
        $this->getJson('/shieldon/api/v1/rules', api($slow))->assertOk();
        $throttled = $this->getJson('/shieldon/api/v1/rules', api($slow))->assertStatus(429)->json();

        expect($this->schema->errors($throttled, $errors['Throttled']['schema']))->toBe([])
            ->and($this->schema->shapeErrors($throttled, $errors['Throttled']['example'], $errors['Throttled']['schema']))->toBe([]);
    });
});

describe('the error shape', function () {
    it('hides a server error and names a status it has no word for', function () {
        $hidden = ApiResponses::error(new JsonResponse(['message' => 'SQLSTATE secret detail', 'exception' => 'PDOException'], 500));
        $plain = ApiResponses::error(new Response('<html>', 418));
        $empty = ApiResponses::error(new Response('', 599));

        expect($hidden->getData(true))->toBe(['error' => ['code' => 'server_error', 'message' => 'Something went wrong on the server.']])
            ->and($plain->getData(true))->toBe(['error' => ['code' => 'error', 'message' => 'I\'m a teapot']])
            ->and($empty->getData(true))->toBe(['error' => ['code' => 'server_error', 'message' => 'Something went wrong on the server.']])
            ->and($plain->headers->get('Content-Type'))->toBe('application/json');
    });

    it('needs a key in the request', function () {
        app(KeyController::class)->show(Request::create('/shieldon/api/v1/key'));
    })->throws(UnauthorizedHttpException::class);
});
