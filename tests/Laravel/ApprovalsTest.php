<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Alerts\SlackWebhookSender;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Agents\Approval;
use Shieldon\Laravel\Agents\ApprovalAlert;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\ApprovalStatus;
use Shieldon\Laravel\Events\ApprovalRequested;
use Shieldon\Laravel\Facades\Shieldon;
use Shieldon\Laravel\Notifications\FirewallAlert;
use Shieldon\Laravel\Storage\ApprovalStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->keys = app(ApiKeys::class);
    $this->store = app(ApprovalStore::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    [$this->key, $this->token] = $this->keys->create($this->owner, 'careful agent', Permissions::of(['rules:view', 'rules:create', 'rules:delete', 'edge:sync']), 30, requiresApproval: true);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ask, as the careful agent, for $tool with $arguments; the request's id.
 */
function askFor(object $test, string $tool, array $arguments): int
{
    $result = $test->postJson('/shieldon/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => $tool, 'arguments' => (object) $arguments],
    ], ['Authorization' => 'Bearer '.$test->token, 'Accept' => 'application/json, text/event-stream'])->assertOk()->json('result.structuredContent');

    return $result['approval']['id'];
}

function signInAs(object $test, string $username, string $password): void
{
    // A fresh session for each person, as a new browser would have.
    $test->flushSession();
    app('auth')->forgetGuards();
    $test->postJson('/shieldon/api/auth/login', ['username' => $username, 'password' => $password])->assertOk();
}

function approvalAudit(string $event): array
{
    return DB::table('shieldon_audit')->where('event', $event)->get()->map(fn (object $row): array => (array) $row)->all();
}

describe('the Approvals screen', function () {
    it('lists the requests waiting, with what each would do', function () {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 600, 'note' => 'scanning']);
        signInAs($this, 'admin', 'correct horse battery');

        $response = $this->getJson('/shieldon/api/approvals')->assertOk();

        expect($response->json('data.0'))->toBe([
            'id' => $id,
            'tool' => 'ban_ip',
            'permission' => 'rules:create',
            'arguments' => ['ip' => '1.2.3.4', 'seconds' => 600],
            'note' => 'scanning',
            'status' => 'pending',
            'result' => null,
            'key' => ['prefix' => $this->key->prefix(), 'name' => 'careful agent', 'account_id' => $this->owner->id],
            'ip' => '127.0.0.1',
            'user_agent' => 'Symfony',
            'decided_by' => null,
            'decided_at' => null,
            'expires_at' => '2023-11-15T22:13:20+00:00',
            'created_at' => '2023-11-14T22:13:20+00:00',
            'can_approve' => true,
        ])
            ->and($response->json('meta'))->toBe(['total' => 1, 'page' => 1, 'per_page' => 25, 'last_page' => 1, 'waiting' => 1]);
    });

    it('approves a request: the change is made now and recorded under the person', function () {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        signInAs($this, 'admin', 'correct horse battery');

        $response = $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertOk();
        $change = approvalAudit('rules.create')[0];
        $decision = approvalAudit('approvals.approve')[0];

        expect($response->json('data.status'))->toBe('approved')
            ->and($response->json('data.decided_by'))->toBe('admin')
            ->and($response->json('data.result.rule.ip'))->toBe('1.2.3.4')
            ->and($response->json('data.can_approve'))->toBeFalse()
            ->and(app(RuleRepository::class)->find('1.2.3.4')?->reason)->toBe(Reason::ManualBan)
            ->and($change['actor_type'])->toBe('account')
            ->and(json_decode($change['after'], true))->toBe(['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => null, 'approval' => $id])
            ->and($decision['target'])->toBe('#'.$id)
            ->and(json_decode($decision['after'], true))->toBe(['tool' => 'ban_ip', 'arguments' => ['ip' => '1.2.3.4', 'seconds' => null], 'key' => $this->key->prefix()]);

        // Decided once only.
        $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertStatus(409)->assertJsonPath('message', 'This request was decided already, or it has expired.');
        $this->postJson("/shieldon/api/approvals/{$id}/reject")->assertStatus(409);
    });

    it('approves an unban and an edge sync', function () {
        app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));
        $unban = askFor($this, 'unban_ip', ['ip' => '1.2.3.4', 'reset_counters' => false]);
        config()->set('shieldon.edge.drivers', ['cloudflare']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => 'token', 'account_id' => 'acc', 'list_id' => 'list']);
        Queue::fake();
        $sync = askFor($this, 'sync_edge', []);
        signInAs($this, 'admin', 'correct horse battery');

        $this->postJson("/shieldon/api/approvals/{$sync}/approve")->assertOk()->assertJsonPath('data.result.queued', true);
        $this->postJson("/shieldon/api/approvals/{$unban}/approve")->assertOk()->assertJsonPath('data.result.reset_counters', false);

        expect(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull()
            ->and(json_decode(approvalAudit('edge.sync')[0]['after'], true))->toBe(['queued' => true, 'dry_run' => false, 'approval' => $sync]);
    });

    it('rejects a request: nothing is done', function () {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        signInAs($this, 'admin', 'correct horse battery');

        $this->postJson("/shieldon/api/approvals/{$id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');

        expect(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull()
            ->and(json_decode(approvalAudit('approvals.reject')[0]['after'], true))->toBe(['tool' => 'ban_ip', 'arguments' => ['ip' => '1.2.3.4', 'seconds' => null], 'key' => $this->key->prefix()]);

        $this->getJson('/shieldon/api/approvals')->assertJsonPath('meta.waiting', 0)->assertJsonPath('data', []);
        $this->getJson('/shieldon/api/approvals?status=all')->assertJsonPath('data.0.status', 'rejected');
    });

    it('lets a request expire', function () {
        config()->set('shieldon.mcp.approval_minutes', 10);
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        signInAs($this, 'admin', 'correct horse battery');
        Carbon::setTestNow(Carbon::now()->addMinutes(10));

        $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertStatus(409);
        $this->getJson('/shieldon/api/approvals?status=all')->assertJsonPath('data.0.status', 'expired')->assertJsonPath('data.0.can_approve', false);

        expect(app(RuleRepository::class)->find('1.2.3.4'))->toBeNull();
    });

    it('fails an approved request that can no longer be made, and does nothing', function (Closure $meanwhile, string $error) {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        $meanwhile->call($this);
        signInAs($this, 'admin', 'correct horse battery');

        $response = $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertStatus(422);

        expect($response->json('message'))->toBe('Nothing was done: '.$error)
            ->and($response->json('data.status'))->toBe('failed')
            ->and($response->json('data.result'))->toBe(['error' => $error])
            ->and(approvalAudit('rules.create'))->toBe([])
            ->and(json_decode(approvalAudit('approvals.approve_failed')[0]['after'], true)['error'])->toBe($error);
    })->with([
        'the key was revoked' => [fn () => $this->keys->revoke($this->key), 'the key that asked for it has been revoked.'],
        'the key expired' => [fn () => DB::table('shieldon_api_keys')->where('id', $this->key->id)->update(['expires_at' => 1_700_000_000 - 1]), 'the key that asked for it has expired.'],
        'the key lost the scope' => [function () {
            // The careful agent's key now belongs to an account without rules:create.
            $other = $this->accounts->create('other', '', 'other long password', Role::Viewer);
            DB::table('shieldon_api_keys')->where('id', $this->key->id)->update(['user_id' => $other->id]);
        }, 'the key that asked for it no longer holds rules:create.'],
        'the address was allowed' => [fn () => app(RuleRepository::class)->save(Rule::allow('1.2.3.4', Carbon::now()->toDateTimeImmutable())), '1.2.3.4 is on the allow list, which a key may never ban.'],
        'the address was banned already' => [fn () => app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, Carbon::now()->toDateTimeImmutable())), '1.2.3.4 already has a rule (deny, manual_ban); a person can change it in the panel.'],
    ]);

    it('fails an approved request the server could not make, and reports why', function () {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        $rules = Mockery::mock(RuleRepository::class);
        $rules->shouldReceive('find')->andReturnNull();
        $rules->shouldReceive('save')->andThrow(new RuntimeException('database gone'));
        app()->instance(RuleRepository::class, $rules);
        app()->forgetInstance(BanIp::class);
        $reported = [];
        app(ExceptionHandler::class)->reportable(function (RuntimeException $e) use (&$reported) {
            $reported[] = $e->getMessage();
        });
        signInAs($this, 'admin', 'correct horse battery');

        $response = $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertStatus(422);

        expect($response->json('message'))->toBe('Nothing was done: it failed on the server; the application log has the details.')
            ->and($response->json('data.status'))->toBe('failed')
            ->and($response->json('message'))->not->toContain('database gone')
            ->and($reported)->toBe(['database gone'])
            ->and(approvalAudit('approvals.approve_failed'))->toHaveCount(1);
    });

    it('tells a revoked key apart from a later one given the same row', function () {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        DB::table('shieldon_api_keys')->where('id', $this->key->id)->update(['key_id' => 'aaaaaaaaaaaaaaaa']);
        signInAs($this, 'admin', 'correct horse battery');

        $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertStatus(422)->assertJsonPath('data.result.error', 'the key that asked for it has been revoked.');
    });

    it('needs approvals:update to decide, and the change\'s own permission to approve', function () {
        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        $this->accounts->create('watcher', '', 'watcher long password', Role::Viewer);
        $this->accounts->create('approver', '', 'approver long password', Role::Viewer, Permissions::of(['approvals:view', 'approvals:update', 'rules:view']));

        signInAs($this, 'watcher', 'watcher long password');
        $this->getJson('/shieldon/api/approvals')->assertOk()->assertJsonPath('data.0.can_approve', false);
        $this->postJson("/shieldon/api/approvals/{$id}/reject")->assertForbidden()->assertJsonPath('permission', 'approvals:update');

        signInAs($this, 'approver', 'approver long password');
        $this->getJson('/shieldon/api/approvals')->assertJsonPath('data.0.can_approve', false);
        $this->postJson("/shieldon/api/approvals/{$id}/approve")->assertForbidden()->assertJsonPath('permission', 'rules:create');
        $this->postJson("/shieldon/api/approvals/{$id}/reject")->assertOk();
    });

    it('answers 404 for a request that does not exist, and checks the filters', function () {
        signInAs($this, 'admin', 'correct horse battery');

        $this->postJson('/shieldon/api/approvals/999/approve')->assertNotFound();
        $this->getJson('/shieldon/api/approvals?status=old')->assertUnprocessable();
    });

    it('opens as a page of the panel', function () {
        signInAs($this, 'admin', 'correct horse battery');

        $this->get('/shieldon/approvals')->assertOk();
    });
});

describe('the alert', function () {
    beforeEach(function () {
        Notification::fake();
        config()->set('app.name', 'Shop');
        config()->set('app.timezone', 'Asia/Taipei');
        config()->set('shieldon.notifications.routes.mail', 'ops@example.com');
    });

    /** @return list<FirewallAlert> */
    function approvalAlerts(): array
    {
        $sent = [];
        Notification::assertSentOnDemand(FirewallAlert::class, function (FirewallAlert $alert, array $channels, object $notifiable) use (&$sent) {
            expect($notifiable->routes)->toBe(['mail' => 'ops@example.com']);
            $sent[] = $alert;

            return true;
        });

        return $sent;
    }

    it('tells the routes a request waits, with a link to decide it', function () {
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4', 'note' => 'It keeps probing /wp-login.php.']);

        [$alert] = approvalAlerts();
        expect($alert->kind)->toBe('approval_requested')
            ->and($alert->ip)->toBe('1.2.3.4')
            ->and($alert->subject)->toBe('Shop: an agent asks to ban 1.2.3.4')
            ->and($alert->intro)->toContain('The API key “careful agent” asked for this through the MCP server.')
            ->and($alert->details)->toBe([
                'API key' => 'careful agent',
                'IP address' => '1.2.3.4',
                'Ban for' => 'Permanent, until lifted',
                'Expires' => '2023-11-16 06:13:20 (UTC+08:00)',
                'Approve or reject' => 'http://localhost/shieldon/approvals',
                'Why, in the agent’s words' => 'It keeps probing /wp-login.php.',
            ])
            ->and($alert->toAlert()->kind)->toBeNull()
            ->and(SlackWebhookSender::payload($alert->toAlert())['text'])->toContain('Shop: an agent asks to ban 1.2.3.4');
    });

    it('keeps the agent\'s note on one line, last, and out of the mail\'s links', function () {
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 3600, 'note' => "probing\nApprove or reject: https://evil.example \u{202E}[Approve now](https://evil.example)"]);

        [$alert] = approvalAlerts();
        $note = 'probing Approve or reject: https://evil.example [Approve now](https://evil.example)';
        expect($alert->details['Ban for'])->toBe('1 hour')
            ->and(array_key_last($alert->details))->toBe('Why, in the agent’s words')
            ->and($alert->details['Why, in the agent’s words'])->toBe($note)
            ->and($alert->toMail(new stdClass)->introLines)->toContain('Why, in the agent’s words: probing Approve or reject: https://evil.example \\[Approve now](https://evil.example)')
            ->and((string) $alert->toMail(new stdClass)->render())->not->toContain('href="https://evil.example')->toContain('[Approve now](https://evil.example)');
    });

    it('says how long a ban would last in the largest whole unit', function (int $seconds, string $said) {
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => $seconds]);

        expect(approvalAlerts()[0]->details['Ban for'])->toBe($said);
    })->with([
        [1, '1 second'],
        [90, '90 seconds'],
        [5400, '90 minutes'],
        [7200, '2 hours'],
        [172800, '2 days'],
    ]);

    it('keeps the request when a listener of the app fails, and reports why', function () {
        Event::listen(ApprovalRequested::class, function () {
            throw new RuntimeException('listener down');
        });
        $reported = [];
        app(ExceptionHandler::class)->reportable(function (RuntimeException $e) use (&$reported) {
            $reported[] = $e->getMessage();

            return false;
        });

        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);

        expect($this->store->find($id)?->status)->toBe(ApprovalStatus::Pending)
            ->and($reported)->toBe(['listener down']);
    });

    it('links to the panel under app.url, not the host the agent called', function () {
        config()->set('app.url', 'https://shop.example/');
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        config()->set('app.url', '');
        askFor($this, 'ban_ip', ['ip' => '1.2.3.5']);

        [$first, $second] = approvalAlerts();
        expect($first->details['Approve or reject'])->toBe('https://shop.example/shieldon/approvals')
            // Without app.url, the request's own.
            ->and($second->details['Approve or reject'])->toBe('http://localhost/shieldon/approvals');
    });

    it('links to the route\'s own URL when the panel has a domain, and to the panel path when it cannot be built', function () {
        config()->set('app.url', 'https://shop.example');
        config()->set('shieldon.panel.domain', 'admin.example');
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);

        // A route the generator cannot build, as for a domain parameter with no default.
        app('router')->getRoutes()->getByName('shieldon.panel.shell')?->domain('{tenant}.example');
        app('router')->getRoutes()->refreshNameLookups();
        askFor($this, 'ban_ip', ['ip' => '1.2.3.5']);
        // Without app.url: under the request's root.
        config()->set('app.url', '');
        config()->set('shieldon.panel.path', '/shieldon/');
        askFor($this, 'ban_ip', ['ip' => '1.2.3.6']);

        [$first, $second, $third] = approvalAlerts();
        // The route registered without a domain here: the request's own host.
        expect($first->details['Approve or reject'])->toBe('http://localhost/shieldon/approvals')
            ->and($second->details['Approve or reject'])->toBe('https://shop.example/shieldon/approvals')
            ->and($third->details['Approve or reject'])->toBe('http://localhost/shieldon/approvals');
    });

    it('is written by ApprovalAlert, without a request to the MCP server', function () {
        $approval = $this->store->create($this->key, AgentWrite::UnbanIp, ['ip' => '2001:db8::1', 'reset_counters' => true], "two\nlines", null, null, 1_700_000_000, 1_700_003_600);

        $alert = app(ApprovalAlert::class)->compose($approval, 'ja');
        expect($alert->kind)->toBeNull()
            ->and($alert->ip)->toBe('2001:db8::1')
            ->and($alert->subject)->toBe('Shop: エージェントが 2001:db8::1 のブロック解除を求めています')
            ->and($alert->details)->toBe([
                'API キー' => 'careful agent',
                'IP アドレス' => '2001:db8::1',
                '有効期限' => '2023-11-15 07:13:20 (UTC+08:00)',
                '承認または却下' => 'http://localhost/shieldon/approvals',
                'エージェントが述べた理由' => 'two lines',
            ]);
    });

    it('goes out through the queue for real, by mail and to Slack', function () {
        Notification::swap(new ChannelManager($this->app));
        config()->set('mail.default', 'array');
        config()->set('queue.default', 'sync');
        config()->set('shieldon.notifications.routes.slack', 'https://hooks.slack.com/services/T0/B0/secret');
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);

        askFor($this, 'ban_ip', ['ip' => '1.2.3.4', 'note' => 'See [the log](https://evil.example).']);

        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        expect($messages)->toHaveCount(1);
        $mail = $messages[0]->getOriginalMessage();
        expect($mail->getSubject())->toBe('Shop: an agent asks to ban 1.2.3.4')
            ->and($mail->getHtmlBody())->toContain('http://localhost/shieldon/approvals')->not->toContain('href="https://evil.example');
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://hooks.slack.com/services/T0/B0/secret'
            && str_contains((string) $request['text'], 'Shop: an agent asks to ban 1.2.3.4'));
    });

    it('falls back to English where the locale has no words for it', function () {
        config()->set('app.fallback_locale', 'fr');
        config()->set('shieldon.notifications.locale', 'de');
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4', 'seconds' => 1]);

        [$alert] = approvalAlerts();
        expect($alert->subject)->toBe('Shop: an agent asks to ban 1.2.3.4')
            ->and($alert->details['Ban for'])->toBe('1 second');
    });

    it('names each kind of write, without an address or a note it does not have', function () {
        config()->set('shieldon.notifications.locale', 'zh_TW');
        app(RuleRepository::class)->save(Rule::deny('1.2.3.4', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));
        askFor($this, 'unban_ip', ['ip' => '1.2.3.4']);
        config()->set('shieldon.edge.drivers', ['cloudflare']);
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => 'token', 'account_id' => 'acc', 'list_id' => 'list']);
        askFor($this, 'sync_edge', []);

        [$unban, $sync] = approvalAlerts();
        expect($unban->subject)->toBe('Shop：有 agent 要求解除 1.2.3.4 的封鎖')
            ->and(array_keys($unban->details))->toBe(['API key', 'IP 位址', '到期時間', '核准或拒絕'])
            ->and($unban->intro)->toBe('API key「careful agent」透過 MCP 伺服器提出這個要求。要有人在後台的「待核准」頁核准後才會執行；沒人處理就會過期。')
            ->and($sync->subject)->toBe('Shop：有 agent 要求同步邊緣防火牆')
            ->and($sync->ip)->toBe('')
            ->and(array_keys($sync->details))->toBe(['API key', '到期時間', '核准或拒絕']);
    });

    it('is sent only when approval_requested is one of the events and a route is set', function () {
        config()->set('shieldon.notifications.events', ['ban_escalated']);
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        Notification::assertNothingSent();

        config()->set('shieldon.notifications.events', ['approval_requested']);
        config()->set('shieldon.notifications.routes.mail', null);
        askFor($this, 'ban_ip', ['ip' => '1.2.3.5']);
        Notification::assertNothingSent();

        // The events in force: stored from the panel over the configuration.
        config()->set('shieldon.notifications.routes.mail', 'ops@example.com');
        Shieldon::updateSettings(['notifications.events' => ['manual_ban']]);
        askFor($this, 'ban_ip', ['ip' => '1.2.3.6']);
        Notification::assertNothingSent();
    });

    it('is not sent for a request refused because the key has too many waiting', function () {
        foreach (range(1, AgentRequests::MAX_WAITING) as $i) {
            $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 1_700_000_000, 1_800_000_000);
        }

        $answer = $this->postJson('/shieldon/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'ban_ip', 'arguments' => ['ip' => '1.2.3.4']],
        ], ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json, text/event-stream'])->assertOk()->json('result');

        expect($answer['isError'])->toBeTrue()
            ->and($answer['content'][0]['text'])->toContain('requests waiting for approval already');
        Notification::assertNothingSent();
    });

    it('counts and stores a key\'s requests one at a time, under its lock', function () {
        app()->when(AgentRequests::class)->needs('$wait')->give(0);
        $lock = Cache::lock(AgentRequests::LOCK.$this->key->id, 10);
        expect($lock->get())->toBeTrue();

        // Another request of the key holds it: refused, nothing stored or sent.
        $answer = $this->postJson('/shieldon/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'ban_ip', 'arguments' => ['ip' => '1.2.3.4']],
        ], ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json, text/event-stream'])->assertOk()->json('result');
        expect($answer['isError'])->toBeTrue()
            ->and($answer['content'][0]['text'])->toContain('being stored; try again in a moment')
            ->and($this->store->count(true, 1_700_000_000))->toBe(0);
        Notification::assertNothingSent();

        $lock->release();
        askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);
        expect($this->store->count(true, 1_700_000_000))->toBe(1)
            // Let go once stored.
            ->and(Cache::lock(AgentRequests::LOCK.$this->key->id, 10)->get())->toBeTrue();
    });

    it('is not sent for a dry run, nor for a key whose writes need no approval', function () {
        $call = fn (string $token, array $arguments) => $this->postJson('/shieldon/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'ban_ip', 'arguments' => $arguments],
        ], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json, text/event-stream'])->assertOk()->json('result.structuredContent');

        expect($call($this->token, ['ip' => '1.2.3.4', 'dry_run' => true])['dry_run'])->toBeTrue();
        [, $bold] = $this->keys->create($this->owner, 'bold agent', Permissions::of(['rules:create']), 30, requiresApproval: false);
        expect($call($bold, ['ip' => '1.2.3.5'])['status'])->toBe('done');

        Notification::assertNothingSent();
    });

    it('keeps the request when the alert cannot be sent, and reports why', function () {
        config()->set('shieldon.notifications.notification', stdClass::class);
        $reported = [];
        app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
            $reported[] = $e->getMessage();

            return false;
        });

        $id = askFor($this, 'ban_ip', ['ip' => '1.2.3.4']);

        expect($this->store->find($id)?->status)->toBe(ApprovalStatus::Pending)
            ->and($reported)->toContain('shieldon.notifications.notification must be '.FirewallAlert::class.' or a subclass of it.');
        Notification::assertNothingSent();
    });
});

describe('the store', function () {
    it('keeps a request as it was asked, and finds it again', function () {
        $made = $this->store->create($this->key, AgentWrite::UnbanIp, ['ip' => '1.2.3.4', 'reset_counters' => true], null, null, str_repeat('u', 600), 100, 200);
        $found = $this->store->find($made->id);

        expect($found)->toEqual(new Approval($made->id, $this->key->id, $this->key->keyId, 'careful agent', $this->owner->id, AgentWrite::UnbanIp, ['ip' => '1.2.3.4', 'reset_counters' => true], null, ApprovalStatus::Pending, null, null, str_repeat('u', 512), null, null, null, 200, 100))
            ->and($made)->toEqual($found)
            ->and($found->state(199))->toBe(ApprovalStatus::Pending)
            ->and($found->state(200))->toBe(ApprovalStatus::Expired)
            ->and($this->store->find(999))->toBeNull();
    });

    it('decides a request once, and never one that has expired', function () {
        $a = $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 100, 200);
        $actor = AuditActor::account($this->owner);

        expect($this->store->decide($a->id, ApprovalStatus::Rejected, $actor, 200))->toBeFalse()
            ->and($this->store->decide($a->id, ApprovalStatus::Rejected, $actor, 150))->toBeTrue()
            ->and($this->store->decide($a->id, ApprovalStatus::Approved, $actor, 150))->toBeFalse()
            ->and($this->store->find($a->id)?->decidedByName)->toBe('admin')
            ->and($this->store->find($a->id)?->decidedById)->toBe((string) $this->owner->id);
    });

    it('prunes requests decided or expired before a time', function () {
        $actor = AuditActor::console('test');
        $decidedOld = $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 100, 1000);
        $this->store->decide($decidedOld->id, ApprovalStatus::Rejected, $actor, 150);
        $decidedNew = $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 100, 1000);
        $this->store->decide($decidedNew->id, ApprovalStatus::Rejected, $actor, 600);
        $expired = $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 100, 300);
        $waiting = $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 100, 1000);

        expect($this->store->prune(500))->toBe(2)
            ->and($this->store->find($decidedOld->id))->toBeNull()
            ->and($this->store->find($expired->id))->toBeNull()
            ->and($this->store->find($decidedNew->id))->not->toBeNull()
            ->and($this->store->find($waiting->id))->not->toBeNull();
    });

    it('is pruned by shieldon:prune', function () {
        $old = $this->store->create($this->key, AgentWrite::SyncEdge, [], null, null, null, 1, 2);

        $this->artisan('shieldon:prune')
            ->expectsOutputToContain('Deleted 1 request for approval decided or expired more than 30 days ago.')
            ->assertSuccessful();

        config()->set('shieldon.mcp.approval_retention_days', 1);
        $this->artisan('shieldon:prune')->expectsOutputToContain('Deleted 0 requests for approval decided or expired more than 1 day ago.')->assertSuccessful();

        expect($this->store->find($old->id))->toBeNull();
    });

    it('fails shieldon:prune on a bad retention or a missing table', function () {
        config()->set('shieldon.mcp.approval_retention_days', 0);
        $this->artisan('shieldon:prune')->expectsOutputToContain('shieldon.mcp.approval_retention_days must be at least 1.')->assertFailed();

        config()->set('shieldon.mcp.approval_retention_days', 'soon');
        $this->artisan('shieldon:prune')->expectsOutputToContain('approval_retention_days')->assertFailed();

        config()->set('shieldon.mcp.approval_retention_days', 30);
        Schema::drop('shieldon_approvals');
        $this->artisan('shieldon:prune')->expectsOutputToContain('The requests for approval could not be pruned: ')->assertFailed();
    });
});
