<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Auth\Totp;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Audit\AuditEntry;
use Shieldon\Laravel\Audit\AuditQuery;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Enums\AuditActorType;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Jobs\SyncEdgeFirewall;
use Shieldon\Laravel\Storage\AuditStore;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Core\Fakes\LogoFiles;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_765_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    $this->store = app(AuditStore::class);
    $this->rules = app(RuleRepository::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Sign in to the panel as one of its accounts.
 */
function auditSignIn(object $test, string $username = 'admin', string $password = 'correct horse battery'): void
{
    $test->withHeader('User-Agent', 'AuditTest/1.0')
        ->postJson('/shieldon/api/auth/login', ['username' => $username, 'password' => $password])
        ->assertOk();
}

/**
 * The audit log, oldest first.
 *
 * @return list<AuditEntry>
 */
function auditEntries(): array
{
    return array_reverse(app(AuditStore::class)->query(new AuditQuery(limit: 1000)));
}

/**
 * The events the audit log holds, oldest first.
 *
 * @return list<string>
 */
function auditEvents(): array
{
    return array_map(static fn (AuditEntry $entry): string => $entry->event, auditEntries());
}

function lastAudit(): AuditEntry
{
    $entries = auditEntries();

    return $entries[count($entries) - 1];
}

describe('signing in and out', function () {
    it('records a sign-in with who, the address and the user agent', function () {
        auditSignIn($this);

        $entry = lastAudit();

        expect($entry->event)->toBe('session.login')
            ->and($entry->resource)->toBe('session')
            ->and($entry->actor)->toEqual(new AuditActor(AuditActorType::Account, (string) $this->owner->id, 'admin'))
            ->and($entry->target)->toBe('admin')
            ->and($entry->after)->toBe(['two_factor' => false])
            ->and($entry->ip)->toBe('127.0.0.1')
            ->and($entry->userAgent)->toBe('AuditTest/1.0')
            ->and($entry->createdAt)->toBe(1_765_000_000);
    });

    it('records a failed password with the username tried, never the password', function () {
        $this->postJson('/shieldon/api/auth/login', ['username' => 'Nobody', 'password' => 'a wrong password'])->assertUnprocessable();

        $entry = lastAudit();

        expect($entry->event)->toBe('session.login_failed')
            ->and($entry->actor)->toEqual(AuditActor::guest())
            ->and($entry->target)->toBe('Nobody')
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain('a wrong password');
    });

    it('records a wrong code and the sign-in with a second factor, and the sign-out', function () {
        $twoFactor = app(TwoFactor::class);
        $secret = $twoFactor->begin($this->owner)['secret'];
        $twoFactor->confirm($this->owner, Totp::code($secret, Carbon::now()->getTimestamp()));
        Carbon::setTestNow(Carbon::now()->addSeconds(60));

        auditSignIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => '000000'])->assertUnprocessable();
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($secret, Carbon::now()->getTimestamp())])->assertOk();
        $this->postJson('/shieldon/api/auth/logout')->assertOk();
        // Signed out already: nothing more to record.
        $this->postJson('/shieldon/api/auth/logout')->assertOk();

        expect(auditEvents())->toBe(['session.two_factor_failed', 'session.login', 'session.logout'])
            ->and(auditEntries()[1]->after)->toBe(['two_factor' => true, 'with' => 'totp'])
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain($secret);
    });

    it('records a sign-in with a recovery code and how many are left, never the code', function () {
        $twoFactor = app(TwoFactor::class);
        $secret = $twoFactor->begin($this->owner)['secret'];
        $codes = $twoFactor->confirm($this->owner, Totp::code($secret, Carbon::now()->getTimestamp()));

        auditSignIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => $codes[0]])->assertOk();

        expect(lastAudit()->event)->toBe('session.login')
            ->and(lastAudit()->after)->toBe(['two_factor' => true, 'with' => 'recovery_code', 'codes_left' => 9])
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain($codes[0]);
    });

    it('records each confirmation of a change and the factor used, right or wrong', function () {
        $twoFactor = app(TwoFactor::class);
        $secret = $twoFactor->begin($this->owner)['secret'];
        $codes = $twoFactor->confirm($this->owner, Totp::code($secret, Carbon::now()->getTimestamp()));
        Carbon::setTestNow(Carbon::now()->addSeconds(60));

        auditSignIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => $codes[0]])->assertOk();
        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'wrong password!!'])->assertUnprocessable();
        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertOk();
        $this->postJson('/shieldon/api/auth/confirm', ['code' => '000000'])->assertUnprocessable();
        $this->postJson('/shieldon/api/auth/confirm', ['code' => Totp::code($secret, Carbon::now()->getTimestamp())])->assertOk();
        $this->postJson('/shieldon/api/auth/confirm', ['code' => $codes[1]])->assertOk();

        $entries = array_slice(auditEntries(), 1);

        expect(array_map(static fn (AuditEntry $entry): string => $entry->event, $entries))
            ->toBe(['session.confirm_failed', 'session.confirm', 'session.confirm_failed', 'session.confirm', 'session.confirm'])
            ->and(array_map(static fn (AuditEntry $entry): ?array => $entry->after, $entries))->toBe([
                ['with' => 'password'],
                ['with' => 'password'],
                ['with' => 'code'],
                ['with' => 'totp'],
                ['with' => 'recovery_code', 'codes_left' => 8],
            ])
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain($codes[1])->not->toContain('correct horse');
    });
});

describe('the account\'s own changes', function () {
    beforeEach(function () {
        auditSignIn($this);
    });

    it('records a password changed, and a wrong current password, never either password', function () {
        $this->putJson('/shieldon/api/account/password', ['current_password' => 'not my password', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertUnprocessable();
        $this->putJson('/shieldon/api/account/password', ['current_password' => 'correct horse battery', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertOk();

        expect(auditEvents())->toBe(['session.login', 'session.confirm_failed', 'account.password'])
            ->and(auditEntries()[1]->after)->toBe(['with' => 'current_password'])
            ->and(lastAudit()->actor->name)->toBe('admin')
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain('a brand new password')->not->toContain('correct horse');
    });

    it('records a wrong code while setting up the second factor, then the second factor turned on, new recovery codes and the second factor turned off, never a secret or a code', function () {
        $secret = $this->postJson('/shieldon/api/account/two-factor')->assertOk()->json('secret');
        $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => '000000'])->assertUnprocessable();
        $codes = $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => Totp::code($secret, Carbon::now()->getTimestamp())])
            ->assertOk()
            ->json('recovery_codes');
        $fresh = $this->postJson('/shieldon/api/account/two-factor/recovery-codes')->assertOk()->json('recovery_codes');
        $this->deleteJson('/shieldon/api/account/two-factor')->assertNoContent();

        $log = json_encode(DB::table('shieldon_audit')->get());

        expect(auditEvents())->toBe(['session.login', 'account.two_factor_setup_failed', 'account.two_factor_enabled', 'account.recovery_codes', 'account.two_factor_disabled'])
            ->and($log)->not->toContain($secret)
            ->and($log)->not->toContain($codes[0])
            ->and($log)->not->toContain($fresh[0]);
    });
});

describe('accounts', function () {
    beforeEach(function () {
        auditSignIn($this);
    });

    it('records each change to an account with its role and permissions before and after', function () {
        $id = $this->postJson('/shieldon/api/users', ['username' => 'viewer', 'name' => 'Vic', 'password' => 'viewer long password', 'role' => 'viewer'])
            ->assertCreated()
            ->json('data.id');
        $this->putJson('/shieldon/api/users/'.$id, ['name' => 'Victor', 'role' => 'operator', 'permissions' => ['rules:view']])->assertOk();
        // Saved again without a change: nothing new in the log.
        $this->putJson('/shieldon/api/users/'.$id, ['name' => 'Victor', 'role' => 'operator', 'permissions' => ['rules:view']])->assertOk();
        $this->putJson('/shieldon/api/users/'.$id.'/password', ['password' => 'another long password'])->assertNoContent();
        $this->deleteJson('/shieldon/api/users/'.$id.'/two-factor')->assertNoContent();
        $this->putJson('/shieldon/api/users/two-factor-policy', ['roles' => ['admin']])->assertOk();
        $this->putJson('/shieldon/api/users/two-factor-policy', ['roles' => ['admin']])->assertOk();
        $this->deleteJson('/shieldon/api/users/'.$id)->assertNoContent();

        $entries = auditEntries();

        expect(auditEvents())->toBe([
            'session.login', 'users.create', 'users.update', 'users.password', 'users.two_factor_reset', 'users.two_factor_policy', 'users.delete',
        ])
            ->and($entries[1]->target)->toBe('viewer')
            ->and($entries[1]->before)->toBeNull()
            ->and($entries[1]->after)->toBe(['name' => 'Vic', 'role' => 'viewer', 'permissions' => Role::Viewer->preset()->toArray()])
            ->and($entries[2]->before)->toBe(['name' => 'Vic', 'role' => 'viewer', 'permissions' => Role::Viewer->preset()->toArray()])
            ->and($entries[2]->after)->toBe(['name' => 'Victor', 'role' => 'operator', 'permissions' => ['rules:view']])
            ->and($entries[3]->before)->toBeNull()
            ->and($entries[3]->after)->toBeNull()
            ->and($entries[4]->after)->toBe(['two_factor' => false])
            ->and($entries[5]->target)->toBeNull()
            ->and($entries[5]->before)->toBe(['roles' => []])
            ->and($entries[5]->after)->toBe(['roles' => ['admin']])
            ->and($entries[6]->before)->toBe(['name' => 'Victor', 'role' => 'operator', 'permissions' => ['rules:view']])
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain('long password');
    });

    it('records nothing for a change refused', function () {
        $this->deleteJson('/shieldon/api/users/'.$this->owner->id)->assertUnprocessable();

        expect(auditEvents())->toBe(['session.login']);
    });
});

describe('rules', function () {
    beforeEach(function () {
        auditSignIn($this);
    });

    it('records a rule added, replaced and removed, with the rule before and after', function () {
        $this->postJson('/shieldon/api/rules', ['ip' => '192.0.2.7', 'type' => 'deny', 'seconds' => 60])->assertCreated();
        $this->putJson('/shieldon/api/rules/192.0.2.7', ['type' => 'allow'])->assertOk();
        $this->putJson('/shieldon/api/rules/192.0.2.8', ['type' => 'deny'])->assertOk();
        $this->deleteJson('/shieldon/api/rules/192.0.2.7')->assertNoContent();
        $this->deleteJson('/shieldon/api/rules/192.0.2.8?reset_counters=0')->assertNoContent();

        $entries = auditEntries();

        expect(auditEvents())->toBe(['session.login', 'rules.create', 'rules.update', 'rules.create', 'rules.delete', 'rules.delete'])
            ->and($entries[1]->target)->toBe('192.0.2.7')
            ->and($entries[1]->after)->toBe(['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => '2025-12-06T05:47:40+00:00'])
            ->and($entries[2]->before)->toBe($entries[1]->after)
            ->and($entries[2]->after)->toBe(['type' => 'allow', 'reason' => 'ip_allowed', 'expires_at' => null])
            ->and($entries[3]->before)->toBeNull()
            ->and($entries[4]->after)->toBe(['reset_counters' => false])
            ->and($entries[5]->after)->toBe(['reset_counters' => false])
            ->and($entries[5]->before)->toBe(['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => null]);
    });

    it('records the bans and unbans of shieldon:ban and shieldon:unban', function () {
        $this->artisan('shieldon:ban', ['ip' => '192.0.2.9'])->assertSuccessful();
        $this->artisan('shieldon:ban', ['ip' => '192.0.2.9', '--seconds' => '60'])->assertSuccessful();
        $this->artisan('shieldon:unban', ['ip' => '192.0.2.9', '--keep-counters' => true])->assertSuccessful();
        $this->artisan('shieldon:unban', ['ip' => '192.0.2.9'])->assertSuccessful();

        $entries = auditEntries();

        expect(auditEvents())->toBe(['session.login', 'rules.create', 'rules.update', 'rules.delete'])
            ->and($entries[1]->actor)->toEqual(new AuditActor(AuditActorType::Console, null, 'artisan shieldon:ban'))
            ->and($entries[1]->ip)->toBeNull()
            ->and($entries[1]->userAgent)->toBeNull()
            ->and($entries[2]->before)->toBe(['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => null])
            ->and($entries[3]->actor->name)->toBe('artisan shieldon:unban')
            ->and($entries[3]->after)->toBe(['reset_counters' => false]);
    });
});

describe('settings, the logo and the edge', function () {
    beforeEach(function () {
        auditSignIn($this);
    });

    it('records the settings changed with their values, and the credentials by key only', function () {
        $this->putJson('/shieldon/api/settings', [
            'values' => [
                'edge.max_entries' => 50,
                'edge.dry_run' => false,
                'edge.providers.cloudflare.api_token' => 'cf-token-in-clear',
                'edge.providers.aws.secret_access_key' => null,
                'edge.providers.azure.client_secret' => '',
            ],
            'forget' => ['edge.providers.google.credentials', 'edge.never_block'],
        ])->assertOk();
        // The same value again changes nothing worth recording.
        $this->putJson('/shieldon/api/settings', ['values' => ['edge.max_entries' => 50], 'forget' => []])->assertOk();

        $entries = auditEntries();

        expect(auditEvents())->toBe(['session.login', 'settings.update', 'edge_credentials.update'])
            ->and($entries[1]->target)->toBe('edge.max_entries, edge.dry_run')
            ->and($entries[1]->before)->toBe(['edge.max_entries' => 1000, 'edge.dry_run' => false])
            ->and($entries[1]->after)->toBe(['edge.max_entries' => 50, 'edge.dry_run' => false])
            ->and($entries[2]->resource)->toBe('edge_credentials')
            ->and($entries[2]->before)->toBeNull()
            ->and($entries[2]->after)->toBe([
                'set' => ['edge.providers.cloudflare.api_token'],
                'cleared' => ['edge.providers.aws.secret_access_key', 'edge.providers.azure.client_secret'],
                'forgotten' => ['edge.providers.google.credentials'],
            ])
            ->and(json_encode(DB::table('shieldon_audit')->get()))->not->toContain('cf-token-in-clear');
    });

    it('records the logo uploaded and removed', function () {
        $this->post('/shieldon/api/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.svg', LogoFiles::SVG)], ['Accept' => 'application/json'])->assertOk();
        $this->deleteJson('/shieldon/api/logo')->assertOk();

        expect(auditEvents())->toBe(['session.login', 'settings.logo_update', 'settings.logo_delete'])
            ->and(auditEntries()[1]->after)->toBe(['format' => 'svg', 'bytes' => strlen(LogoFiles::SVG)]);
    });

    it('records a sync asked for and the changes to the blocklists', function () {
        Bus::fake([SyncEdgeFirewall::class]);
        app()->instance(EdgeHttp::class, new FakeCloudflare);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
        $this->rules->save(Rule::deny('198.51.100.2', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));

        $this->postJson('/shieldon/api/edge/sync')->assertOk();
        $this->postJson('/shieldon/api/edge/blocklist', ['ip' => '198.51.100.1'])->assertCreated();
        $this->postJson('/shieldon/api/edge/blocklist/remove', ['addresses' => ['198.51.100.1', '198.51.100.9'], 'keep_ban' => false])->assertOk();
        $this->postJson('/shieldon/api/edge/blocklist/remove', ['addresses' => ['198.51.100.9'], 'keep_ban' => false])->assertOk();
        $this->postJson('/shieldon/api/edge/blocklist/remove', ['addresses' => ['198.51.100.2'], 'keep_ban' => true])->assertOk();

        $entries = auditEntries();

        expect(auditEvents())->toBe(['session.login', 'edge.sync', 'edge.blocklist_add', 'edge.blocklist_remove', 'edge.blocklist_remove'])
            ->and($entries[1]->after)->toBe(['queued' => true, 'dry_run' => false])
            ->and($entries[2]->target)->toBe('198.51.100.1')
            ->and($entries[2]->after)->toBe(['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => null])
            ->and($entries[3]->target)->toBe('198.51.100.1')
            ->and($entries[3]->after)->toBe(['lifted' => ['198.51.100.1']])
            ->and($entries[4]->after)->toBe(['kept_off' => ['198.51.100.2']]);
    });

    it('records the changes to the edge ranges', function () {
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32']], 'success' => true])]);

        $this->postJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['45.60.0.0/16']])->assertOk();
        $this->deleteJson('/shieldon/api/edge/ranges/cloudflare', ['ranges' => ['45.60.0.0/16']])->assertOk();
        $this->postJson('/shieldon/api/edge/ranges/cloudflare/refresh')->assertOk();
        $this->postJson('/shieldon/api/edge/ranges/cloudflare/reset')->assertOk();
        // Refused: nothing recorded.
        $this->postJson('/shieldon/api/edge/ranges/google/refresh')->assertUnprocessable();

        $entries = auditEntries();
        $shipped = count(app(EdgeRangesStore::class)->ranges(TrustedEdge::Cloudflare)->ranges);

        expect(auditEvents())->toBe(['session.login', 'edge.ranges_add', 'edge.ranges_remove', 'edge.ranges_refresh', 'edge.ranges_reset'])
            ->and($entries[1]->target)->toBe('cloudflare')
            ->and($entries[1]->after)->toBe(['ranges' => ['45.60.0.0/16'], 'added' => 1])
            ->and($entries[2]->after)->toBe(['ranges' => ['45.60.0.0/16'], 'removed' => 1])
            ->and($entries[3]->before['ranges'])->toBe($shipped)
            ->and($entries[3]->after['ranges'])->toBe(2)
            ->and($entries[4]->before['ranges'])->toBe(2)
            ->and($entries[4]->after['ranges'])->toBe($shipped);
    });
});

describe('the app\'s users in gate mode', function () {
    it('names the app\'s user by its email, name or username, or its id', function () {
        config()->set('shieldon.panel.auth', 'gate');
        Gate::define('viewShieldon', fn (?GenericUser $user = null): bool => true);

        $this->actingAs(new GenericUser(['id' => 7, 'email' => 'ops@example.com', 'name' => 'Ops']))->postJson('/shieldon/api/rules', ['ip' => '192.0.2.1', 'type' => 'deny'])->assertCreated();

        expect(lastAudit()->actor)->toEqual(new AuditActor(AuditActorType::AppUser, '7', 'ops@example.com'))
            ->and(AuditActor::appUser(new GenericUser(['id' => 8, 'name' => ' Nina '])))->toEqual(new AuditActor(AuditActorType::AppUser, '8', 'Nina'))
            ->and(AuditActor::appUser(new GenericUser(['id' => 9, 'username' => 'ivan', 'email' => ''])))->toEqual(new AuditActor(AuditActorType::AppUser, '9', 'ivan'))
            ->and(AuditActor::appUser(new GenericUser(['id' => 10])))->toEqual(new AuditActor(AuditActorType::AppUser, '10', '#10'))
            ->and(AuditActor::appUser(new GenericUser(['id' => ['odd']])))->toEqual(new AuditActor(AuditActorType::AppUser, null, '#'))
            ->and(AuditActor::appUser(null))->toEqual(new AuditActor(AuditActorType::AppUser, null, 'guest'));
    });

    it('names a guest the trail cannot place', function () {
        expect(app(AuditTrail::class)->actor(request()))->toEqual(AuditActor::guest());
    });
});

describe('shieldon:admin', function () {
    it('records a password set, a second factor reset and an account deleted', function () {
        $this->accounts->create('viewer', 'Vic', 'viewer long password', Role::Viewer);

        $this->artisan('shieldon:admin', ['task' => 'password', 'username' => 'viewer'])
            ->expectsQuestion('Password (at least 12 characters)', 'another long password')
            ->expectsQuestion('Password again', 'another long password')
            ->assertSuccessful();
        $this->artisan('shieldon:admin', ['task' => 'reset-2fa', 'username' => 'viewer'])->assertSuccessful();
        $this->artisan('shieldon:admin', ['task' => 'create', 'username' => 'ops', '--role' => 'operator'])
            ->expectsQuestion('Password (at least 12 characters)', 'ops long password!')
            ->expectsQuestion('Password again', 'ops long password!')
            ->assertSuccessful();
        $this->artisan('shieldon:admin', ['task' => 'delete', 'username' => 'viewer', '--force' => true])->assertSuccessful();

        $entries = auditEntries();

        expect(auditEvents())->toBe(['users.password', 'users.two_factor_reset', 'users.create', 'users.delete'])
            ->and($entries[0]->actor)->toEqual(AuditActor::console('shieldon:admin'))
            ->and($entries[0]->target)->toBe('viewer')
            ->and($entries[1]->before)->toBe(['two_factor' => false])
            ->and($entries[2]->after)->toBe(['name' => 'ops', 'role' => 'operator', 'permissions' => Role::Operator->preset()->toArray()])
            ->and($entries[3]->before)->toBe(['name' => 'Vic', 'role' => 'viewer', 'permissions' => Role::Viewer->preset()->toArray()]);
    });
});

describe('the trail', function () {
    it('redacts any value under a secret\'s key, at any depth', function () {
        expect(AuditTrail::redact([
            'name' => 'x',
            'password' => 'p',
            'nested' => ['api_token' => 't', 'list' => [['client_secret' => 's']], 'Recovery_Codes' => ['a']],
            0 => 'kept',
        ]))->toBe([
            'name' => 'x',
            'password' => AuditTrail::REDACTED,
            'nested' => ['api_token' => AuditTrail::REDACTED, 'list' => [['client_secret' => AuditTrail::REDACTED]], 'Recovery_Codes' => AuditTrail::REDACTED],
            0 => 'kept',
        ]);
    });

    it('redacts what a caller passes by mistake before it is stored', function () {
        app(AuditTrail::class)->console('test', AuditEvent::UserPasswordSet, 'x', ['password' => 'old'], ['password' => 'new']);

        expect(lastAudit()->before)->toBe(['password' => AuditTrail::REDACTED])
            ->and(lastAudit()->after)->toBe(['password' => AuditTrail::REDACTED]);
    });

    it('reports a failure to write and lets the change stand', function () {
        $reported = [];
        $this->mock(ExceptionHandler::class)->shouldReceive('report')->andReturnUsing(function (Throwable $e) use (&$reported): void {
            $reported[] = $e;
        });
        Schema::drop('shieldon_audit');

        app(AuditTrail::class)->console('test', AuditEvent::RuleCreated, '192.0.2.1');

        expect($reported)->toHaveCount(1);
    });

    it('lists the resources in order, each the part of its events before the dot', function () {
        expect(AuditEvent::resources())->toBe(['session', 'account', 'users', 'api_keys', 'approvals', 'rules', 'components', 'settings', 'edge_credentials', 'edge'])
            ->and(AuditEvent::CredentialsUpdated->resource())->toBe('edge_credentials');
    });
});

describe('the store', function () {
    beforeEach(function () {
        $add = fn (AuditActor $actor, AuditEvent $event, int $at) => $this->store->add($actor, $event->value, $event->resource(), null, null, null, null, null, $at);
        $add(new AuditActor(AuditActorType::Account, '1', 'admin'), AuditEvent::Login, 100);
        $add(new AuditActor(AuditActorType::AppUser, '7', 'Ops@Example.com'), AuditEvent::RuleCreated, 200);
        $add(new AuditActor(AuditActorType::AppUser, '8', 'per_cent%!'), AuditEvent::RuleDeleted, 300);
        $add(AuditActor::console('shieldon:ban'), AuditEvent::RuleCreated, 400);
    });

    it('filters by part of the actor\'s name in any case, taking % and _ as text', function (string $actor, array $names) {
        expect(array_map(static fn (AuditEntry $entry): string => $entry->actor->name, $this->store->query(new AuditQuery(actor: $actor))))->toBe($names);
    })->with([
        'case' => ['ops@', ['Ops@Example.com']],
        'percent' => ['%', ['per_cent%!']],
        'underscore' => ['r_c', ['per_cent%!']],
        'escape' => ['%!', ['per_cent%!']],
        'empty' => ['', ['artisan shieldon:ban', 'per_cent%!', 'Ops@Example.com', 'admin']],
    ]);

    it('filters by resource, event and time, pages and counts', function () {
        $events = fn (AuditQuery $query): array => array_map(static fn (AuditEntry $entry): int => $entry->createdAt, $this->store->query($query));

        expect($events(new AuditQuery(resource: 'rules')))->toBe([400, 300, 200])
            ->and($events(new AuditQuery(event: 'rules.create')))->toBe([400, 200])
            ->and($events(new AuditQuery(since: 200, until: 400)))->toBe([300, 200])
            ->and($events(new AuditQuery(limit: 2, offset: 1)))->toBe([300, 200])
            ->and($this->store->count(new AuditQuery(resource: 'rules')))->toBe(3);
    });

    it('prunes the entries older than a time', function () {
        expect($this->store->prune(300))->toBe(2)
            ->and($this->store->count(new AuditQuery))->toBe(2);
    });

    it('reads a row written by hand as well as it can', function () {
        DB::table('shieldon_audit')->insert([
            'actor_type' => 'robot', 'actor_id' => null, 'actor_name' => 'x', 'event' => 'rules.create', 'resource' => 'rules',
            'target' => null, 'before' => '{not json', 'after' => '"text"', 'ip' => null, 'user_agent' => null, 'created_at' => 500,
        ]);

        $entry = $this->store->query(new AuditQuery(limit: 1))[0];

        expect($entry->actor->type)->toBe(AuditActorType::Guest)
            ->and($entry->before)->toBeNull()
            ->and($entry->after)->toBeNull();
    });

    it('cuts what is too long for its column', function () {
        $id = $this->store->add(new AuditActor(AuditActorType::AppUser, str_repeat('1', 80), str_repeat('n', 300)), 'rules.create', 'rules', str_repeat('t', 300), null, null, '192.0.2.1', str_repeat('u', 600), 600);
        $row = DB::table('shieldon_audit')->where('id', $id)->first();

        expect(strlen($row->actor_id))->toBe(64)
            ->and(strlen($row->actor_name))->toBe(191)
            ->and(strlen($row->target))->toBe(255)
            ->and(strlen($row->user_agent))->toBe(512);
    });
});

describe('the Audit page\'s API', function () {
    beforeEach(function () {
        auditSignIn($this);
        $this->postJson('/shieldon/api/rules', ['ip' => '192.0.2.7', 'type' => 'deny'])->assertCreated();
    });

    it('lists the entries newest first, with who, what and when', function () {
        $response = $this->getJson('/shieldon/api/audit')->assertOk();

        expect($response->json('meta'))->toBe(['total' => 2, 'page' => 1, 'per_page' => 25, 'last_page' => 1])
            ->and($response->json('data.0'))->toBe([
                'id' => 2,
                'actor' => ['type' => 'account', 'id' => (string) $this->owner->id, 'name' => 'admin'],
                'event' => 'rules.create',
                'resource' => 'rules',
                'target' => '192.0.2.7',
                'before' => null,
                'after' => ['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => null],
                'ip' => '127.0.0.1',
                'user_agent' => 'AuditTest/1.0',
                'created_at' => '2025-12-06T05:46:40+00:00',
            ])
            ->and($response->json('data.1.event'))->toBe('session.login');
    });

    it('filters by actor, resource, event and time, and pages', function (array $query, array $events) {
        expect($this->getJson('/shieldon/api/audit?'.http_build_query($query))->assertOk()->json('data.*.event'))->toBe($events);
    })->with([
        'actor' => [['actor' => 'ADM'], ['rules.create', 'session.login']],
        'no actor' => [['actor' => 'nobody'], []],
        'resource' => [['resource' => 'session'], ['session.login']],
        'event' => [['event' => 'rules.create'], ['rules.create']],
        'since' => [['since' => '2025-12-06T05:46:41Z'], []],
        'until' => [['until' => '2025-12-06T05:46:41+00:00'], ['rules.create', 'session.login']],
        'page' => [['page' => 2, 'per_page' => 1], ['session.login']],
    ]);

    it('refuses a filter it does not know', function (array $query, string $field) {
        $this->getJson('/shieldon/api/audit?'.http_build_query($query))->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'resource' => [['resource' => 'logs'], 'resource'],
        'event' => [['event' => 'rules.explode'], 'event'],
        'since' => [['since' => 'tomorrow'], 'since'],
        'per page' => [['per_page' => 101], 'per_page'],
    ]);

    it('is for accounts with audit:view only', function () {
        $this->accounts->create('ops', '', 'ops long password!', Role::Operator);
        $this->postJson('/shieldon/api/auth/logout')->assertOk();
        auditSignIn($this, 'ops', 'ops long password!');

        $this->getJson('/shieldon/api/audit')->assertForbidden();
    });

    it('opens the Audit page of the panel', function () {
        $this->get('/shieldon/audit')->assertOk();
    });
});

describe('shieldon:prune', function () {
    beforeEach(function () {
        $this->store->add(AuditActor::guest(), 'session.login_failed', 'session', null, null, null, null, null, Carbon::now()->getTimestamp() - 400 * 86400);
        $this->store->add(AuditActor::guest(), 'session.login_failed', 'session', null, null, null, null, null, Carbon::now()->getTimestamp() - 10 * 86400);
    });

    it('deletes the entries older than shieldon.audit.retention_days', function () {
        $this->artisan('shieldon:prune')
            ->expectsOutputToContain('Deleted 1 audit log entry older than 365 days.')
            ->assertSuccessful();

        expect($this->store->count(new AuditQuery))->toBe(1);
    });

    it('takes --audit-days instead', function () {
        $this->artisan('shieldon:prune', ['--audit-days' => '1'])
            ->expectsOutputToContain('Deleted 2 audit log entries older than 1 day.')
            ->assertSuccessful();
    });

    it('keeps every entry when the retention is null', function () {
        config()->set('shieldon.audit.retention_days', null);

        $this->artisan('shieldon:prune')->doesntExpectOutputToContain('audit log')->assertSuccessful();

        expect($this->store->count(new AuditQuery))->toBe(2);
    });

    it('refuses a retention that is not a number of days', function (mixed $days, string $message) {
        config()->set('shieldon.audit.retention_days', $days);

        $this->artisan('shieldon:prune')->expectsOutputToContain($message)->assertFailed();
    })->with([
        'zero' => [0, 'must be at least 1'],
        'text' => ['a year', 'shieldon.audit.retention_days'],
    ]);

    it('refuses an --audit-days that is not a whole number', function () {
        $this->artisan('shieldon:prune', ['--audit-days' => '0'])->expectsOutputToContain('--audit-days must be a whole number')->assertFailed();
    });

    it('says when the audit table is missing', function () {
        Schema::drop('shieldon_audit');

        $this->artisan('shieldon:prune')->expectsOutputToContain('Run "php artisan migrate"')->assertFailed();
    });
});
