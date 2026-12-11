<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Agents\Approval;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\ApprovalStatus;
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
