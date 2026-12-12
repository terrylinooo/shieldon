<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Auth\Totp;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\AccountException;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Storage\AccountStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])->assertOk();
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('the Users screen', function () {
    it('lists the accounts with the matrix, the role presets and the two-factor policy', function () {
        $this->accounts->create('viewer', 'Vic', 'viewer long password', Role::Viewer);

        $response = $this->getJson('/shieldon/api/users')->assertOk();

        expect($response->json('data.*.username'))->toBe(['admin', 'viewer'])
            ->and($response->json('data.1'))->toBe([
                'id' => 2,
                'username' => 'viewer',
                'name' => 'Vic',
                'role' => 'viewer',
                'permissions' => Role::Viewer->preset()->toArray(),
                'custom' => false,
                'two_factor' => false,
                'last_login_at' => null,
                'last_login_ip' => null,
                'created_at' => '2023-11-14T22:13:20+00:00',
            ])
            ->and($response->json('data.0.last_login_at'))->toBe('2023-11-14T22:13:20+00:00')
            ->and($response->json('matrix.0'))->toBe(['resource' => 'dashboard', 'actions' => ['view'], 'owner_only' => false])
            ->and($response->json('matrix.6'))->toBe(['resource' => 'components', 'actions' => ['view', 'create', 'update', 'delete'], 'owner_only' => false])
            ->and($response->json('matrix.7'))->toBe(['resource' => 'users', 'actions' => ['view', 'create', 'update', 'delete'], 'owner_only' => true])
            ->and($response->json('roles.viewer'))->toBe(Role::Viewer->preset()->toArray())
            ->and($response->json('roles.owner'))->toBe(Permissions::matrix())
            ->and($response->json('policy'))->toBe(['roles' => []]);
    });

    it('creates an account with its role\'s preset or the boxes ticked', function () {
        $this->postJson('/shieldon/api/users', ['username' => 'Viewer', 'name' => '', 'password' => 'viewer long password', 'role' => 'viewer'])
            ->assertCreated()
            ->assertJson(['data' => ['username' => 'viewer', 'name' => 'Viewer', 'role' => 'viewer', 'custom' => false]]);

        $this->postJson('/shieldon/api/users', [
            'username' => 'ops', 'name' => 'Ops', 'password' => 'ops long password!', 'role' => 'operator',
            'permissions' => ['rules:view', 'users:delete', 'logs:view'],
        ])
            ->assertCreated()
            ->assertJson(['data' => ['role' => 'operator', 'permissions' => ['rules:view', 'logs:view'], 'custom' => true]]);

        expect($this->accounts->attempt('ops', 'ops long password!'))->toBeInstanceOf(Account::class);
    });

    it('refuses a username taken or malformed, a short password and unknown permissions', function (array $input, string $field) {
        $this->postJson('/shieldon/api/users', [
            'username' => 'newcomer', 'password' => 'a long password!', 'role' => 'viewer', ...$input,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'taken' => [['username' => 'ADMIN'], 'username'],
        'malformed' => [['username' => 'a b'], 'username'],
        'short' => [['password' => 'short'], 'password'],
        'role' => [['role' => 'root'], 'role'],
        'permission' => [['permissions' => ['rules:explode']], 'permissions'],
        'name' => [['name' => str_repeat('n', 101)], 'name'],
    ]);

    it('changes a role and its permissions, but never demotes the last Owner', function () {
        $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);
        $this->putJson('/shieldon/api/users/99', ['role' => 'viewer'])->assertNotFound();

        $this->putJson('/shieldon/api/users/'.$viewer->id, ['name' => 'Vic', 'role' => 'admin'])
            ->assertOk()
            ->assertJson(['data' => ['name' => 'Vic', 'role' => 'admin', 'permissions' => Role::Admin->preset()->toArray()]]);

        $this->putJson('/shieldon/api/users/'.$this->owner->id, ['name' => 'Ada', 'role' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role' => 'The last Owner cannot be given another role']);

        $this->putJson('/shieldon/api/users/'.$viewer->id, ['role' => 'owner'])->assertOk();
        $this->putJson('/shieldon/api/users/'.$this->owner->id, ['name' => 'Ada', 'role' => 'admin'])->assertOk();
    });

    it('sets another account\'s password, which ends its sessions', function () {
        $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);

        $this->putJson('/shieldon/api/users/'.$viewer->id.'/password', ['password' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/shieldon/api/users/'.$viewer->id.'/password', ['password' => 'a brand new password'])->assertNoContent();

        expect($this->accounts->attempt('viewer', 'a brand new password')?->id)->toBe($viewer->id);
    });

    it('resets another account\'s second factor', function () {
        $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);
        $twoFactor = app(TwoFactor::class);
        $secret = $twoFactor->begin($viewer)['secret'];
        $twoFactor->confirm($viewer, Totp::code($secret, Carbon::now()->getTimestamp()));

        expect($this->accounts->find($viewer->id)?->twoFactor)->toBeTrue();

        $this->deleteJson('/shieldon/api/users/'.$viewer->id.'/two-factor')->assertNoContent();

        expect($this->accounts->find($viewer->id)?->twoFactor)->toBeFalse();
    });

    it('deletes an account, but never the last Owner', function () {
        $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);
        [$key] = app(ApiKeys::class)->create($viewer, 'viewer key', Permissions::of(['rules:view']), 30);

        $this->deleteJson('/shieldon/api/users/'.$viewer->id)->assertNoContent();
        $revoked = DB::table('shieldon_audit')->where('event', 'api_keys.delete')->get();

        expect(app(ApiKeys::class)->all())->toBe([])
            ->and($revoked)->toHaveCount(1)
            ->and($revoked[0]->target)->toBe($key->prefix())
            ->and(json_decode($revoked[0]->before, true)['name'])->toBe('viewer key');

        $this->deleteJson('/shieldon/api/users/'.$this->owner->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account' => 'The last Owner cannot be deleted']);

        expect($this->accounts->all())->toHaveCount(1);
    });

    it('requires two-factor authentication of the roles an Owner picks', function () {
        $this->putJson('/shieldon/api/users/two-factor-policy', ['roles' => ['viewer', 'admin', 'viewer']])
            ->assertOk()
            ->assertExactJson(['policy' => ['roles' => ['admin', 'viewer']]]);

        expect(app(TwoFactorPolicy::class)->requires($this->owner))->toBeFalse()
            ->and(app(TwoFactorPolicy::class)->requires($this->accounts->create('viewer', '', 'viewer long password', Role::Viewer)))->toBeTrue();

        $this->putJson('/shieldon/api/users/two-factor-policy', ['roles' => ['root']])->assertUnprocessable();
        $this->putJson('/shieldon/api/users/two-factor-policy', ['roles' => []])->assertOk()->assertJson(['policy' => ['roles' => []]]);
    });

    it('asks for a confirmation before any change after 15 minutes', function () {
        Carbon::setTestNow(Carbon::now()->addMinutes(16));

        $this->postJson('/shieldon/api/users', ['username' => 'viewer', 'password' => 'viewer long password', 'role' => 'viewer'])->assertStatus(423);
        $this->getJson('/shieldon/api/users')->assertOk();
    });
});

describe('the Account screen', function () {
    it('shows the account and its second factor', function () {
        $this->getJson('/shieldon/api/account')
            ->assertOk()
            ->assertJson([
                'data' => ['username' => 'admin'],
                'two_factor' => ['enabled' => false, 'required' => false, 'recovery_left' => 0],
            ]);
    });

    it('changes its own password with the current one, and stays signed in', function () {
        $signedInAt = $this->accounts->find($this->owner->id)->lastLoginAt;
        Carbon::setTestNow(Carbon::now()->addMinute());

        $this->putJson('/shieldon/api/account/password', ['current_password' => 'wrong password!!', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
        $this->putJson('/shieldon/api/account/password', ['current_password' => 'correct horse battery', 'password' => 'a brand new password', 'password_confirmation' => 'another'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->putJson('/shieldon/api/account/password', ['current_password' => 'correct horse battery', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $token = $this->putJson('/shieldon/api/account/password', ['current_password' => 'correct horse battery', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertOk()
            ->json('csrf_token');

        expect($token)->toBeString();
        $this->getJson('/shieldon/api/dashboard')->assertOk();
        // A new password is not a new sign-in.
        expect($this->accounts->find($this->owner->id)->lastLoginAt)->toBe($signedInAt);
        expect($this->accounts->attempt('admin', 'a brand new password'))->not->toBeNull();
    });

    it('throttles guesses of the current password', function () {
        foreach (range(1, 5) as $ignored) {
            $this->putJson('/shieldon/api/account/password', ['current_password' => 'wrong password!!', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password']);
        }

        $this->putJson('/shieldon/api/account/password', ['current_password' => 'correct horse battery', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson(['reason' => 'throttled']);
    });

    it('sets up two-factor authentication with a QR code, then shows the recovery codes once', function () {
        $begun = $this->postJson('/shieldon/api/account/two-factor')->assertOk()->json();

        expect($begun['secret'])->toMatch('/^[A-Z2-7]{32}$/')
            ->and($begun['uri'])->toStartWith('otpauth://totp/Shieldon%20%28Laravel%29:admin?secret='.$begun['secret']);

        $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $codes = $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => Totp::code($begun['secret'], Carbon::now()->getTimestamp())])->assertOk()->json('recovery_codes');

        expect($codes)->toHaveCount(10);
        $this->getJson('/shieldon/api/account')->assertJson(['data' => ['two_factor' => true], 'two_factor' => ['enabled' => true, 'recovery_left' => 10]]);

        // Already on: neither a new secret nor another confirmation.
        $this->postJson('/shieldon/api/account/two-factor')->assertUnprocessable()->assertJsonValidationErrors('two_factor');
        $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => Totp::code($begun['secret'], Carbon::now()->getTimestamp() + 30)])->assertUnprocessable();

        $new = $this->postJson('/shieldon/api/account/two-factor/recovery-codes')->assertOk()->json('recovery_codes');
        expect($new)->toHaveCount(10)->not->toBe($codes);

        $this->deleteJson('/shieldon/api/account/two-factor')->assertNoContent();
        $this->getJson('/shieldon/api/account')->assertJson(['two_factor' => ['enabled' => false]]);
        $this->postJson('/shieldon/api/account/two-factor/recovery-codes')->assertUnprocessable()->assertJsonValidationErrors('two_factor');
    });

    it('throttles setup code guesses', function () {
        $this->postJson('/shieldon/api/account/two-factor')->assertOk();

        foreach (range(1, 5) as $ignored) {
            $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => '000000']);
        }

        $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => '000000'])
            ->assertStatus(429)
            ->assertJson(['reason' => 'throttled']);
    });

    it('refuses to confirm what was never begun', function () {
        $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => '000000'])->assertUnprocessable();
    });
});

describe('the account rules', function () {
    it('keeps a name within its length and fills it with the username', function () {
        expect(fn () => $this->accounts->update($this->owner, str_repeat('n', 101), Role::Owner))->toThrow(AccountException::class, 'A name has at most 100 characters.')
            ->and($this->accounts->update($this->owner, '  ', Role::Owner)->name)->toBe('admin');
    });

    it('reads who is an Owner from the table, not from an account read earlier', function () {
        $second = $this->accounts->create('second', '', 'second long password', Role::Owner);
        $staleOwner = $this->owner;

        $this->accounts->update($second, '', Role::Viewer);

        expect(fn () => $this->accounts->delete($staleOwner))->toThrow(AccountException::class, 'The last Owner cannot be deleted')
            ->and(fn () => $this->accounts->update($staleOwner, '', Role::Admin))->toThrow(AccountException::class, 'The last Owner cannot be given another role')
            ->and($this->accounts->find($this->owner->id)?->role)->toBe(Role::Owner);

        // A demoted Owner is no longer protected.
        $this->accounts->delete($second);
        expect($this->accounts->find($second->id))->toBeNull();
    });

    it('refuses a password that is too long', function () {
        expect(fn () => Accounts::assertPassword(str_repeat('p', Accounts::MAX_PASSWORD + 1)))->toThrow(AccountException::class, 'A password has at most 256 characters.');
    });

    it('checks no password when no account exists', function () {
        app(AccountStore::class)->delete($this->owner->id);

        expect($this->accounts->attempt('admin', 'correct horse battery'))->toBeNull();
    });

    it('drops what is no longer a permission from a stored account, and reads an unknown role as a Viewer', function () {
        DB::table('shieldon_users')->where('id', $this->owner->id)->update(['role' => 'emperor', 'permissions' => '["rules:view","rules:explode"]']);

        $account = $this->accounts->find($this->owner->id);

        expect($account?->role)->toBe(Role::Viewer)
            ->and($account?->permissions->toArray())->toBe(['rules:view'])
            ->and($account?->isCustom())->toBeTrue();
    });
});
