<?php

declare(strict_types=1);

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Request as McpRequest;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Agents\AgentRefused;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Agents\AgentWrites;
use Shieldon\Laravel\Agents\BanGuard;
use Shieldon\Laravel\Agents\McpEndpoint;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelActor;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\PermissionDenied;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\BanRefusal;
use Shieldon\Laravel\Enums\McpStatus;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Http\Middleware\AuthenticateApiKey;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Mcp\Tools\CheckIp;
use Shieldon\Laravel\ShieldonServiceProvider;
use Shieldon\Laravel\Storage\ApprovalStore;
use Shieldon\Tests\Core\Fakes\FakeResolver;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->keys = app(ApiKeys::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    [$this->key, $this->token] = $this->keys->create($this->owner, 'agent', Permissions::of(ApiKeys::SCOPES), 30);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A JSON-RPC request to the MCP server, as an MCP client sends it.
 */
function mcp(object $test, ?string $token, string $method, array $params = []): TestResponse
{
    $headers = ['Accept' => 'application/json, text/event-stream'];

    if ($token !== null) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    return $test->postJson('/shieldon/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], $headers);
}

/**
 * A tool's answer: [its structured content, whether it is an error, its text].
 *
 * @return array{0: array<string, mixed>|null, 1: bool, 2: string}
 */
function callTool(object $test, string $token, string $name, array $arguments = []): array
{
    $result = mcp($test, $token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments])->assertOk()->json('result');

    return [$result['structuredContent'] ?? null, (bool) ($result['isError'] ?? false), (string) ($result['content'][0]['text'] ?? '')];
}

function busThatFails(): void
{
    $bus = Mockery::mock(Dispatcher::class);
    $bus->shouldReceive('dispatch')->andThrow(new RuntimeException('queue down'));
    app()->instance(Dispatcher::class, $bus);
    app()->forgetInstance(QueueEdgeSync::class);
}

function mcpAudit(string $event): array
{
    return DB::table('shieldon_audit')->where('event', $event)->get()->map(fn (object $row): array => (array) $row)->all();
}

describe('the MCP endpoint', function () {
    it('lets in only a valid API key, as the REST API does', function () {
        expect(mcp($this, null, 'tools/list')->assertUnauthorized()->headers->get('WWW-Authenticate'))->toStartWith('Bearer');
        mcp($this, 'shd_nope', 'tools/list')->assertUnauthorized();
        mcp($this, $this->token, 'ping')->assertOk()->assertJsonPath('result', []);
    });

    it('is not there in gate mode, where keys do not exist', function () {
        config()->set('shieldon.panel.auth', 'gate');
        Gate::define('viewShieldon', fn () => true);

        mcp($this, $this->token, 'tools/list')->assertNotFound();
    });

    it('says who it is, and lists only the tools the key may use', function () {
        mcp($this, $this->token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'Shieldon')
            ->assertJsonPath('result.serverInfo.version', Firewall::VERSION);

        $all = collect(mcp($this, $this->token, 'tools/list')->assertOk()->json('result.tools'))->pluck('name')->all();

        [, $reader] = $this->keys->create($this->owner, 'reader', Permissions::of(['rules:view', 'logs:view']), 30);
        $read = collect(mcp($this, $reader, 'tools/list')->json('result.tools'));

        expect($all)->toBe(['get_dashboard', 'search_logs', 'list_rules', 'check_ip', 'explain_ip', 'get_edge_status', 'ban_ip', 'unban_ip', 'sync_edge'])
            ->and($read->pluck('name')->all())->toBe(['search_logs', 'list_rules', 'check_ip', 'explain_ip'])
            ->and($read->firstWhere('name', 'check_ip')['annotations']['readOnlyHint'])->toBeTrue()
            ->and($read->firstWhere('name', 'check_ip')['inputSchema']['required'])->toBe(['ip']);
    });

    it('lists no tools for a key whose account must set up a second factor first', function () {
        app(TwoFactorPolicy::class)->put([Role::Owner], Carbon::now()->getTimestamp());

        expect(mcp($this, $this->token, 'tools/list')->json('result.tools'))->toBe([]);
    });

    it('can be switched off, and sits under the panel\'s path with the key check in front', function () {
        $boot = function (bool $enabled): Router {
            config()->set('shieldon.mcp.enabled', $enabled);
            $router = new Router(app('events'), app());
            app()->instance('router', $router);
            Route::clearResolvedInstance('router');
            (new ShieldonServiceProvider(app()))->boot($router);
            $router->getRoutes()->refreshNameLookups();

            return $router;
        };

        $on = $boot(true)->getRoutes()->getByName('shieldon.mcp');
        $off = $boot(false)->getRoutes()->getByName('shieldon.mcp');

        // Without laravel/mcp there is nothing to register.
        app()->bind(McpEndpoint::class, fn (): McpEndpoint => new McpEndpoint(app('config'), app('url'), false));
        $missing = $boot(true)->getRoutes()->getByName('shieldon.mcp');

        expect($missing)->toBeNull()
            ->and($on->uri())->toBe('shieldon/mcp')
            ->and($on->gatherMiddleware())->toContain(AuthenticateApiKey::class.':mcp')
            ->and($on->gatherMiddleware())->not->toContain('web')
            ->and($off)->toBeNull();
    });
});

describe('the read tools', function () {
    it('give the dashboard and the edge status as the panel does', function () {
        [$dashboard, $error] = callTool($this, $this->token, 'get_dashboard');
        [$edge] = callTool($this, $this->token, 'get_edge_status');

        expect($error)->toBeFalse()
            ->and($dashboard)->toHaveKeys(['stats', 'status'])
            ->and($edge)->toHaveKeys(['drivers', 'dry_run', 'syncs']);
    });

    it('search the logs and list the rules with the panel\'s filters', function () {
        app(LogRepository::class)->append(new LogEntry('1.2.3.4', Action::Deny, Reason::MinutelyLimit, Carbon::now()->toDateTimeImmutable(), path: '/login'));
        app(LogRepository::class)->append(new LogEntry('5.6.7.8', Action::Challenge, Reason::SecondlyLimit, Carbon::now()->toDateTimeImmutable()));
        app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));

        [$logs] = callTool($this, $this->token, 'search_logs', ['ip' => '1.2.3.4', 'per_page' => 10, 'unknown' => ['x']]);
        [$rules] = callTool($this, $this->token, 'list_rules', ['type' => 'deny']);
        [, $error, $text] = callTool($this, $this->token, 'search_logs', ['action' => 'explode']);

        expect($logs['data'])->toHaveCount(1)
            ->and($logs['data'][0]['path'])->toBe('/login')
            ->and($logs['meta']['per_page'])->toBe(10)
            ->and($rules['data'][0]['ip'])->toBe('1.2.3.4')
            ->and($error)->toBeTrue()
            ->and($text)->toContain('action');
    });

    it('check an address: its rule and whether a key may ban it', function () {
        app(RuleRepository::class)->save(Rule::allow('1.2.3.4', Carbon::now()->toDateTimeImmutable()));

        [$allowed] = callTool($this, $this->token, 'check_ip', ['ip' => '1.2.3.4']);
        [$private] = callTool($this, $this->token, 'check_ip', ['ip' => '10.0.0.1']);
        [$free] = callTool($this, $this->token, 'check_ip', ['ip' => '9.9.9.9']);
        [, $missing, $why] = callTool($this, $this->token, 'check_ip');
        [, $bad, $badWhy] = callTool($this, $this->token, 'check_ip', ['ip' => 'nope']);

        expect($allowed)->toMatchArray(['ip' => '1.2.3.4', 'state' => 'allowed', 'never_banned_by_keys' => 'allowed'])
            ->and($private)->toMatchArray(['state' => 'none', 'never_banned_by_keys' => 'reserved', 'rule' => null])
            ->and($private['never_banned_because'])->toContain('private or reserved')
            ->and($free)->toMatchArray(['state' => 'none', 'never_banned_by_keys' => null, 'never_banned_because' => null])
            ->and($missing)->toBeTrue()->and($why)->toContain('Give the IP address')
            ->and($bad)->toBeTrue()->and($badWhy)->toContain('"nope" is not a valid IP address');
    });

    it('explain why an address is blocked, or why not', function (?Closure $setUp, string $state, string $says) {
        $now = Carbon::now()->toDateTimeImmutable();
        $setUp?->call($this, $now);

        [$explained] = callTool($this, $this->token, 'explain_ip', ['ip' => '1.2.3.4']);

        expect($explained['state'])->toBe($state)
            ->and($explained['explanation'])->toContain($says);
    })->with([
        'no rule, no log' => [null, 'none', '1.2.3.4 has no stored rule: each request is judged by the lists and filters as it comes. The log holds nothing for it.'],
        'a ban for good' => [function ($now) {
            app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, $now));
            app(LogRepository::class)->append(new LogEntry('1.2.3.4', Action::Deny, Reason::ManualBan, $now, method: 'POST', path: '/login'));
        }, 'banned', '1.2.3.4 is banned (manual_ban) since 2023-11-14T22:13:20+00:00, for good: every request is refused. The log holds 1 entry for it; the last, at 2023-11-14T22:13:20+00:00, was deny (manual_ban) for POST /login.'],
        'the firewall\'s own ban' => [function ($now) {
            app(RuleRepository::class)->save(Rule::temporaryDeny('1.2.3.4', Reason::MinutelyLimit, $now, $now->modify('+1 hour')));
            app(LogRepository::class)->append(new LogEntry('1.2.3.4', Action::Challenge, null, $now));
            app(LogRepository::class)->append(new LogEntry('1.2.3.4', Action::Challenge, null, $now));
        }, 'temporarily_banned', 'banned for a while by the firewall itself (minutely_limit) since 2023-11-14T22:13:20+00:00, until 2023-11-14T23:13:20+00:00; solving the CAPTCHA lifts it. The log holds 2 entries for it; the last, at 2023-11-14T22:13:20+00:00, was challenge for GET /.'],
        'an allow' => [fn ($now) => app(RuleRepository::class)->save(Rule::allow('1.2.3.4', $now)), 'allowed', 'is allowed since 2023-11-14T22:13:20+00:00, for good: the firewall lets it through.'],
        'an expired rule' => [fn ($now) => app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, $now->modify('-2 hours'), $now->modify('-1 hour'))), 'none', 'has no stored rule'],
    ]);

    it('show the recent log entries with an explanation', function () {
        app(LogRepository::class)->append(new LogEntry('1.2.3.4', Action::Deny, Reason::UserAgentDenied, Carbon::now()->toDateTimeImmutable()));

        [$explained] = callTool($this, $this->token, 'explain_ip', ['ip' => '1.2.3.4']);

        expect($explained['logged'])->toBe(1)
            ->and($explained['recent'][0]['reason'])->toBe('user_agent_denied');
    });
});

describe('the write tools', function () {
    it('ban an address at once with a key that needs no approval, and record it under the key', function () {
        [$done] = callTool($this, $this->token, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 3600, 'note' => 'credential stuffing']);

        $row = mcpAudit('rules.create')[0];

        expect($done)->toMatchArray(['status' => 'done', 'tool' => 'ban_ip'])
            ->and($done['rule']['type'])->toBe('deny')
            ->and($done['rule']['seconds_left'])->toBe(3600)
            ->and(app(RuleRepository::class)->find('1.2.3.4')?->reason)->toBe(Reason::ManualBan)
            ->and($row['actor_type'])->toBe('api_key')
            ->and($row['actor_id'])->toBe($this->key->keyId)
            ->and(json_decode($row['after'], true))->toBe(['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => '2023-11-14T23:13:20+00:00']);
    });

    it('say what a write would do on a dry run, and do nothing', function () {
        app(RuleRepository::class)->save(Rule::deny('5.6.7.8', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));

        [$ban] = callTool($this, $this->token, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 60, 'dry_run' => true]);
        [$unban] = callTool($this, $this->token, 'unban_ip', ['ip' => '5.6.7.8', 'dry_run' => true]);

        expect($ban)->toBe([
            'dry_run' => true,
            'tool' => 'ban_ip',
            'would' => ['ip' => '1.2.3.4', 'seconds' => 60, 'expires_at' => '2023-11-14T22:14:20+00:00', 'edge_sync' => false],
            'needs_approval' => false,
            'bans_left_this_hour' => 20,
        ])
            ->and($unban['would']['ban']['ip'])->toBe('5.6.7.8')
            ->and($unban['would']['reset_counters'])->toBeTrue()
            ->and(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull()
            ->and(app(RuleRepository::class)->find('5.6.7.8'))->not->toBeNull()
            ->and(DB::table('shieldon_audit')->whereIn('event', ['rules.create', 'rules.delete'])->count())->toBe(0);
    });

    it('lift a ban and start the counts over, unless asked not to', function () {
        $now = Carbon::now()->toDateTimeImmutable();
        app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, $now));
        app(RuleRepository::class)->save(Rule::temporaryDeny('5.6.7.8', Reason::MinutelyLimit, $now, $now->modify('+1 hour')));

        [$lifted] = callTool($this, $this->token, 'unban_ip', ['ip' => '1.2.3.4']);
        [$kept] = callTool($this, $this->token, 'unban_ip', ['ip' => '5.6.7.8', 'reset_counters' => false]);
        [, $error, $text] = callTool($this, $this->token, 'unban_ip', ['ip' => '1.2.3.4']);

        expect($lifted)->toMatchArray(['status' => 'done', 'reset_counters' => true])
            ->and($lifted['lifted']['ip'])->toBe('1.2.3.4')
            ->and($kept['reset_counters'])->toBeFalse()
            ->and(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull()
            ->and($error)->toBeTrue()
            ->and($text)->toBe('1.2.3.4 has no ban to lift.')
            ->and(json_decode(mcpAudit('rules.delete')[1]['after'], true))->toBe(['reset_counters' => false]);
    });

    it('refuse to ban an address that has a rule, or to lift an allow', function () {
        app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));
        app(RuleRepository::class)->save(Rule::allow('5.6.7.8', Carbon::now()->toDateTimeImmutable()));

        [, $error, $text] = callTool($this, $this->token, 'ban_ip', ['ip' => '1.2.3.4']);
        [, $allowError, $allowText] = callTool($this, $this->token, 'unban_ip', ['ip' => '5.6.7.8']);

        expect($error)->toBeTrue()
            ->and($text)->toBe('1.2.3.4 already has a rule (deny, manual_ban); a person can change it in the panel.')
            ->and($allowError)->toBeTrue()
            ->and($allowText)->toBe('5.6.7.8 has no ban to lift.');
    });

    it('queue an edge sync, or say why not', function () {
        Queue::fake();
        [, $off, $offText] = callTool($this, $this->token, 'sync_edge', ['dry_run' => true]);

        config()->set('shieldon.edge.drivers', ['cloudflare']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => 'token', 'account_id' => 'acc', 'list_id' => 'list']);
        [$dry] = callTool($this, $this->token, 'sync_edge', ['dry_run' => true]);
        [$queued] = callTool($this, $this->token, 'sync_edge', ['note' => 'push the new bans']);

        expect($off)->toBeTrue()
            ->and($offText)->toBe('No edge firewall is switched on.')
            ->and($dry['would'])->toBe(['drivers' => ['cloudflare'], 'dry_run' => false])
            ->and($queued)->toBe(['status' => 'done', 'tool' => 'sync_edge', 'queued' => true, 'dry_run' => false])
            ->and(json_decode(mcpAudit('edge.sync')[0]['after'], true))->toBe(['queued' => true, 'dry_run' => false]);
        Queue::assertPushed(SyncEdgeFirewall::class);
    });

    it('say plainly when the edge setup is broken or the sync cannot be queued', function () {
        config()->set('shieldon.edge.drivers', ['cloudflare']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => 'token', 'account_id' => 'acc', 'list_id' => 'list']);
        // Settings are read as each request asks for them, so a bad one
        // set after the writes are built reaches them.
        $writes = app(AgentWrites::class);
        config()->set('shieldon.edge.max_entries', 'many');

        expect(fn () => $writes->preview(AgentWrite::SyncEdge, []))->toThrow(AgentRefused::class, 'The edge firewalls are not set up right: ');

        config()->set('shieldon.edge.max_entries', 1000);
        busThatFails();
        [, $failed, $failedText] = callTool($this, $this->token, 'sync_edge');

        expect($failed)->toBeTrue()
            ->and($failedText)->toStartWith('The sync could not be queued: ');
    });

    it('check the arguments', function () {
        [, $error, $text] = callTool($this, $this->token, 'ban_ip', ['ip' => 'nope']);
        [, $seconds, $secondsText] = callTool($this, $this->token, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 0]);
        [, $note] = callTool($this, $this->token, 'ban_ip', ['ip' => '1.2.3.4', 'note' => str_repeat('x', 501)]);

        expect($error)->toBeTrue()
            ->and($text)->toContain('"nope" is not a valid IP address.')
            ->and($seconds)->toBeTrue()
            ->and($secondsText)->toContain('seconds')
            ->and($note)->toBeTrue();
    });
});

describe('the hard limits', function () {
    it('never let a key ban a reserved range, the server\'s own address, an allowed address or a verified crawler', function (string $ip, string $refusal) {
        config()->set('shieldon.edge.never_block', ['203.0.114.0/24']);
        config()->set('shieldon.rules.ip.allow', ['198.51.101.7']);
        app(RuleRepository::class)->save(Rule::allow('8.8.8.8', Carbon::now()->toDateTimeImmutable()));
        // Googlebot, verified by DNS on an earlier visit.
        app()->instance(HostnameResolver::class, new FakeResolver(['66.249.66.1' => 'crawl-66-249-66-1.googlebot.com'], ['crawl-66-249-66-1.googlebot.com' => ['66.249.66.1']]));
        app(TrustedBotRule::class)->inspect(new Visitor('66.249.66.1', 'Mozilla/5.0 (compatible; Googlebot/2.1)'));

        [, $error, $text] = callTool($this, $this->token, 'ban_ip', ['ip' => $ip]);
        [, $dryError, $dryText] = callTool($this, $this->token, 'ban_ip', ['ip' => $ip, 'dry_run' => true]);

        expect($error)->toBeTrue()
            ->and($text)->toBe(BanRefusal::from($refusal)->message($ip))
            ->and($dryError)->toBeTrue()
            ->and($dryText)->toBe($text)
            ->and(app(RuleRepository::class)->find($ip)?->type)->not->toBe(RuleType::Deny)
            // Recorded once: a dry run is not.
            ->and(array_map(fn (array $row) => json_decode($row['after'], true), mcpAudit('rules.ban_refused')))->toBe([['reason' => $refusal]]);
    })->with([
        'private' => ['192.168.1.10', 'reserved'],
        'loopback v6' => ['::1', 'reserved'],
        'documentation' => ['203.0.113.5', 'reserved'],
        'never_block' => ['203.0.114.9', 'never_block'],
        'allow list' => ['198.51.101.7', 'allowed'],
        'allow rule' => ['8.8.8.8', 'allowed'],
        'verified crawler' => ['66.249.66.1', 'trusted_bot'],
    ]);

    it('refuse every ban while the protected addresses cannot be read', function () {
        $guard = app(BanGuard::class);
        config()->set('shieldon.edge.never_block', ['not an address']);

        expect($guard->refusal('1.2.3.4'))->toBe(BanRefusal::Unchecked);
    });

    it('hold a key to its bans an hour, and start over the next hour', function () {
        [, $token] = $this->keys->create($this->owner, 'careful', Permissions::of(['rules:create']), 30, bansPerHour: 2);

        callTool($this, $token, 'ban_ip', ['ip' => '1.1.1.1']);
        [$dry] = callTool($this, $token, 'ban_ip', ['ip' => '1.1.1.2', 'dry_run' => true]);
        callTool($this, $token, 'ban_ip', ['ip' => '1.1.1.2']);
        [, $error, $text] = callTool($this, $token, 'ban_ip', ['ip' => '1.1.1.3']);

        Carbon::setTestNow(Carbon::now()->addHour()->addSecond());
        [$later] = callTool($this, $token, 'ban_ip', ['ip' => '1.1.1.3']);

        expect($dry['bans_left_this_hour'])->toBe(1)
            ->and($error)->toBeTrue()
            ->and($text)->toBe('This key has made as many bans as it may this hour.')
            ->and($later['status'])->toBe('done')
            ->and(json_decode(mcpAudit('rules.ban_refused')[0]['after'], true))->toBe(['reason' => 'limit']);
    });

    it('let a key with no bans an hour ban nothing', function () {
        [, $token] = $this->keys->create($this->owner, 'none', Permissions::of(['rules:create']), 30, bansPerHour: 0);

        [, $error, $text] = callTool($this, $token, 'ban_ip', ['ip' => '1.1.1.1']);

        expect($error)->toBeTrue()->and($text)->toBe(BanRefusal::Limit->message('1.1.1.1'));
    });
});

describe('a key whose writes need approval', function () {
    beforeEach(function () {
        [$this->careful, $this->carefulToken] = $this->keys->create($this->owner, 'careful agent', Permissions::of(['rules:view', 'rules:create', 'rules:delete', 'edge:sync']), 30, requiresApproval: true);
    });

    it('leaves a request for a person instead of making the change', function () {
        [$pending] = callTool($this, $this->carefulToken, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 600, 'note' => ' scanning /wp-admin ']);
        $row = DB::table('shieldon_approvals')->first();
        $audit = mcpAudit('approvals.request')[0];

        expect($pending)->toMatchArray([
            'status' => 'pending',
            'tool' => 'ban_ip',
            'approval' => ['id' => $row->id, 'expires_at' => '2023-11-15T22:13:20+00:00'],
            'message' => 'Nothing is done yet: a person must approve this on the panel\'s Approvals screen first.',
        ])
            ->and(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull()
            ->and($row->status)->toBe('pending')
            ->and($row->key_id)->toBe($this->careful->keyId)
            ->and($row->note)->toBe('scanning /wp-admin')
            ->and(json_decode($row->arguments, true))->toBe(['ip' => '1.2.3.4', 'seconds' => 600])
            ->and($audit['actor_id'])->toBe($this->careful->keyId)
            ->and($audit['target'])->toBe('#'.$row->id)
            ->and(json_decode($audit['after'], true))->toBe(['tool' => 'ban_ip', 'arguments' => ['ip' => '1.2.3.4', 'seconds' => 600], 'note' => 'scanning /wp-admin', 'expires_at' => '2023-11-15T22:13:20+00:00']);
    });

    it('says on a dry run that it would wait for approval', function () {
        [$dry] = callTool($this, $this->carefulToken, 'ban_ip', ['ip' => '1.2.3.4', 'dry_run' => true]);

        expect($dry['needs_approval'])->toBeTrue()
            ->and(DB::table('shieldon_approvals')->count())->toBe(0);
    });

    it('still refuses what a hard limit forbids, without asking anyone', function () {
        [, $error] = callTool($this, $this->carefulToken, 'ban_ip', ['ip' => '10.1.1.1']);

        expect($error)->toBeTrue()
            ->and(DB::table('shieldon_approvals')->count())->toBe(0);
    });

    it('keeps no more than a few dozen requests waiting', function () {
        for ($i = 1; $i <= AgentRequests::MAX_WAITING; $i++) {
            app(ApprovalStore::class)->create($this->careful, AgentWrite::SyncEdge, [], null, null, null, 1_700_000_000, 1_700_100_000);
        }

        [, $error, $text] = callTool($this, $this->carefulToken, 'unban_ip', ['ip' => '1.2.3.4', 'dry_run' => false]);
        app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));
        [, $full, $fullText] = callTool($this, $this->carefulToken, 'unban_ip', ['ip' => '1.2.3.4']);

        expect($error)->toBeTrue()->and($text)->toBe('1.2.3.4 has no ban to lift.')
            ->and($full)->toBeTrue()
            ->and($fullText)->toBe('This key has 50 requests waiting for approval already; wait until a person decides them.');
    });

    it('only reads on the REST API, where nothing waits for approval', function () {
        $this->getJson('/shieldon/api/v1/key', ['Authorization' => 'Bearer '.$this->carefulToken])
            ->assertOk()
            ->assertJsonPath('data.requires_approval', true)
            ->assertJsonPath('data.permissions', ['rules:view']);

        $this->postJson('/shieldon/api/v1/rules', ['ip' => '1.2.3.4', 'type' => 'deny'], ['Authorization' => 'Bearer '.$this->carefulToken])
            ->assertForbidden()
            ->assertJsonPath('error.permission', 'rules:create');
    });
});

describe('the pieces', function () {
    it('refuses a write tool called without a key or without the scope', function () {
        $request = Request::create('/shieldon/mcp', 'POST');
        $auth = app(PanelAuth::class);

        expect(fn () => app(AgentRequests::class)->submit(AgentWrite::SyncEdge, [], $request))->toThrow(PermissionDenied::class);

        // A person in the panel, not a key: write tools are for keys.
        $auth->actAs($request, new PanelActor(Permissions::all(), $this->owner));
        expect(fn () => app(AgentRequests::class)->submit(AgentWrite::SyncEdge, [], $request))->toThrow(PermissionDenied::class);
    });

    it('answers a tool called without its scope with a tool error, not an exception', function () {
        $request = Request::create('/shieldon/mcp', 'POST');
        $auth = app(PanelAuth::class);
        $auth->actAs($request, new PanelActor(Permissions::of(['logs:view']), $this->owner, apiKey: $this->key));
        app()->instance('request', $request);

        $tool = app(CheckIp::class);
        $response = $tool->handle(new McpRequest(['ip' => '1.2.3.4']), $request, $auth);

        expect($tool->shouldRegister($auth, $request))->toBeFalse()
            ->and($tool->shouldRegister($auth, Request::create('/')))->toBeFalse()
            ->and($response->isError())->toBeTrue()
            ->and((string) $response->content())->toBe('This key may not do this: it needs the "rules:view" scope.');
    });

    it('takes its tools, their names and their scopes from McpTool, as the panel does', function () {
        foreach (McpTool::cases() as $tool) {
            $class = app($tool->tool());

            expect($class->name())->toBe($tool->value)
                ->and($class->permissions())->toBe($tool->permissions());

            if ($tool->write() !== null) {
                expect($tool->permissions())->toBe([$tool->write()->permission()]);
            }
        }

        expect(McpTool::cases())->toHaveCount(9);
    });

    it('lets a person\'s ban through the guard untouched', function () {
        $request = Request::create('/');
        app(PanelAuth::class)->actAs($request, new PanelActor(Permissions::all(), $this->owner));

        app(BanGuard::class)->check($request, '10.0.0.1');

        expect(mcpAudit('rules.ban_refused'))->toBe([]);
    });

    it('says a permanent ban goes on to the edge by itself', function () {
        config()->set('shieldon.edge.drivers', ['cloudflare']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => 'token', 'account_id' => 'acc', 'list_id' => 'list']);
        $writes = app(AgentWrites::class);

        expect($writes->preview(AgentWrite::BanIp, ['ip' => '1.2.3.4', 'seconds' => null])['edge_sync'])->toBeTrue()
            ->and($writes->preview(AgentWrite::BanIp, ['ip' => '1.2.3.4', 'seconds' => 60])['edge_sync'])->toBeFalse();

        config()->set('shieldon.edge.sync_on_change', false);
        expect($writes->preview(AgentWrite::BanIp, ['ip' => '1.2.3.4', 'seconds' => null])['edge_sync'])->toBeFalse();
    });

    it('reports a sync it could not queue', function () {
        config()->set('shieldon.edge.drivers', ['cloudflare']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => 'token', 'account_id' => 'acc', 'list_id' => 'list']);
        busThatFails();

        expect(fn () => app(AgentWrites::class)->run(AgentWrite::SyncEdge, [], Request::create('/')))
            ->toThrow(AgentRefused::class, 'The sync could not be queued: ');
    });

    it('lifts a ban gone meanwhile with a refusal', function () {
        expect(fn () => app(AgentWrites::class)->run(AgentWrite::UnbanIp, ['ip' => '1.2.3.4', 'reset_counters' => true], Request::create('/')))
            ->toThrow(AgentRefused::class, '1.2.3.4 has no ban to lift.');
    });
});

/**
 * Pretends the routes are cached (route:cache), for the length of $run.
 */
function withCachedRoutes(Closure $run): mixed
{
    $path = app()->getCachedRoutesPath();
    $had = app()->bound('routes.cached') ? app('routes.cached') : null;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, '<?php return [];');
    app()->instance('routes.cached', true);

    try {
        return $run();
    } finally {
        @unlink($path);
        $had === null ? app()->offsetUnset('routes.cached') : app()->instance('routes.cached', $had);
    }
}

describe('the MCP endpoint\'s state with cached routes', function () {
    it('asks the cached routes, and never calls an endpoint without a route available', function () {
        $endpoint = fn (bool $installed, ?bool $routed, bool $enabled = true): McpStatus => (function () use ($installed, $routed, $enabled): McpStatus {
            config()->set('shieldon.mcp.enabled', $enabled);

            return (new McpEndpoint(app('config'), app('url'), $installed, $routed === null ? null : fn (): bool => $routed))->status();
        })();

        expect($endpoint(true, null))->toBe(McpStatus::Available)
            ->and($endpoint(true, true))->toBe(McpStatus::Available)
            ->and($endpoint(true, false))->toBe(McpStatus::NotRouted)
            // The cache still serves /mcp after the switch was turned off: it is there until re-cached.
            ->and($endpoint(true, true, false))->toBe(McpStatus::Available)
            ->and($endpoint(true, false, false))->toBe(McpStatus::Disabled)
            ->and($endpoint(false, true))->toBe(McpStatus::NotInstalled)
            ->and($endpoint(false, null))->toBe(McpStatus::NotInstalled)
            ->and((new McpEndpoint(app('config'), app('url'), false))->installed())->toBeFalse();
    });

    it('reads the route cache the app has', function () {
        expect(withCachedRoutes(fn (): McpStatus => app(McpEndpoint::class)->status()))->toBe(McpStatus::Available);

        app()->instance(Router::class, new Router(app('events'), app()));

        expect(withCachedRoutes(fn (): McpStatus => app(McpEndpoint::class)->status()))->toBe(McpStatus::NotRouted)
            ->and(app(McpEndpoint::class)->status())->toBe(McpStatus::Available);
    });
});
