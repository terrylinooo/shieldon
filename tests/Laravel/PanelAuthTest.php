<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Auth\Totp;
use Shieldon\Core\Enums\AccessResource;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ClosedGate;
use Shieldon\Laravel\Auth\LoginThrottle;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\PermissionDenied;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Http\Panel\PanelAssets;
use Shieldon\Laravel\Storage\AccountStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
});

afterEach(function () {
    Carbon::setTestNow();
});

function signIn(object $test, string $username = 'admin', string $password = 'correct horse battery'): void
{
    $test->postJson('/shieldon/api/auth/login', ['username' => $username, 'password' => $password])->assertOk();
}

describe('signing in', function () {
    it('keeps guests out of every page and endpoint', function (string $method, string $uri) {
        $this->json($method, $uri)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.', 'reason' => 'unauthenticated']);
    })->with([
        ['GET', '/shieldon/api/dashboard'],
        ['POST', '/shieldon/api/rules'],
        ['GET', '/shieldon/api/settings'],
        ['GET', '/shieldon/api/system'],
        ['POST', '/shieldon/api/system/network-checks'],
        ['GET', '/shieldon/api/users'],
        ['GET', '/shieldon/api/account'],
        ['POST', '/shieldon/api/auth/confirm'],
        ['GET', '/shieldon/logo'],
    ]);

    it('keeps guests out in the local environment too', function () {
        app()->detectEnvironment(fn () => 'local');

        $this->getJson('/shieldon/api/dashboard')->assertUnauthorized();
    });

    it('sends a guest who opens a page to the login page, which loads without signing in', function () {
        $this->get('/shieldon/rules')->assertRedirect('/shieldon/login');

        $this->get('/shieldon/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertSee('"auth":"shieldon"', false)
            ->assertSee('"logo":{"url":null,"custom":false', false);
    });

    it('signs in with the right password, and says who is signed in', function () {
        $this->getJson('/shieldon/api/auth/session')
            ->assertOk()
            ->assertJson(['mode' => 'shieldon', 'state' => 'guest', 'user' => null, 'permissions' => [], 'setup_required' => false]);

        $this->postJson('/shieldon/api/auth/login', ['username' => 'ADMIN ', 'password' => 'correct horse battery'])
            ->assertOk()
            ->assertJson([
                'state' => 'signed_in',
                'user' => ['username' => 'admin', 'name' => 'Ada Admin', 'role' => 'owner', 'two_factor' => false, 'last_login_ip' => '127.0.0.1'],
                'permissions' => Permissions::matrix(),
                'session_minutes' => 30,
            ]);

        $this->getJson('/shieldon/api/dashboard')->assertOk();
        expect($this->accounts->find($this->owner->id)?->lastLoginAt)->toBe(1_700_000_000);
    });

    it('gives a wrong password and an unknown username the same answer, and throttles both', function () {
        $wrong = $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'wrong password!!'])->assertUnprocessable();
        $unknown = $this->postJson('/shieldon/api/auth/login', ['username' => 'nobody', 'password' => 'wrong password!!'])->assertUnprocessable();

        expect($wrong->json())->toBe($unknown->json())
            ->and($wrong->json('errors.username.0'))->toBe('These credentials do not match an account.');

        foreach (range(1, LoginThrottle::PER_USERNAME - 1) as $ignored) {
            $this->postJson('/shieldon/api/auth/login', ['username' => 'nobody', 'password' => 'wrong password!!']);
        }

        // Throttled before the password is checked: even the right one waits.
        $this->postJson('/shieldon/api/auth/login', ['username' => 'nobody', 'password' => 'wrong password!!'])
            ->assertStatus(429)
            ->assertJson(['reason' => 'throttled', 'retry_after' => 60])
            ->assertHeader('Retry-After', '60');

        // Another username from the same address still may, up to the address's limit.
        signIn($this);
    });

    it('throttles one address however many usernames it tries', function () {
        foreach (range(1, LoginThrottle::PER_ADDRESS) as $i) {
            $this->postJson('/shieldon/api/auth/login', ['username' => 'user'.$i, 'password' => 'wrong password!!'])->assertUnprocessable();
        }

        $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])->assertStatus(429);
    });

    it('refuses a password that is too long before hashing it', function () {
        $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => str_repeat('a', Accounts::MAX_PASSWORD + 1)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        expect($this->accounts->attempt('admin', str_repeat('a', Accounts::MAX_PASSWORD + 1)))->toBeNull();
    });

    it('regenerates the session id on sign-in and keeps the app\'s own session keys on sign-out', function () {
        session()->put('app.cart', 'kept');
        $before = session()->getId();

        signIn($this);
        $after = session()->getId();

        $this->postJson('/shieldon/api/auth/logout')
            ->assertOk()
            ->assertJson(['state' => 'guest', 'user' => null]);

        expect($after)->not->toBe($before)
            ->and(session()->getId())->not->toBe($after)
            ->and(session('app.cart'))->toBe('kept');

        $this->getJson('/shieldon/api/dashboard')->assertUnauthorized();
    });

    it('ends a sign-in after the idle minutes, and keeps one alive while it is used', function () {
        config()->set('shieldon.panel.session_minutes', 10);
        signIn($this);

        Carbon::setTestNow(Carbon::now()->addMinutes(9));
        $this->getJson('/shieldon/api/dashboard')->assertOk();

        Carbon::setTestNow(Carbon::now()->addMinutes(9));
        $this->getJson('/shieldon/api/dashboard')->assertOk();

        Carbon::setTestNow(Carbon::now()->addMinutes(11));
        $this->getJson('/shieldon/api/dashboard')->assertUnauthorized();
        $this->getJson('/shieldon/api/auth/session')->assertJson(['state' => 'guest']);
    });

    it('ends every session of an account whose password changes or that is deleted', function () {
        signIn($this);
        $this->accounts->setPassword($this->owner, 'another long password');
        $this->getJson('/shieldon/api/dashboard')->assertUnauthorized();

        $second = $this->accounts->create('second', '', 'second long password', Role::Owner);
        signIn($this, 'second', 'second long password');
        $this->accounts->delete($second);
        $this->getJson('/shieldon/api/dashboard')->assertUnauthorized();
    });

    it('reads the permissions from the account on every request', function () {
        $viewer = $this->accounts->create('viewer', '', 'viewer long password', Role::Admin);
        signIn($this, 'viewer', 'viewer long password');
        $this->getJson('/shieldon/api/dashboard')->assertOk();

        $this->accounts->update($viewer, '', Role::Viewer, Permissions::of(['rules:view']));

        $this->getJson('/shieldon/api/dashboard')
            ->assertForbidden()
            ->assertExactJson(['message' => 'You do not have permission to do this.', 'reason' => 'forbidden', 'permission' => 'dashboard:view']);
    });

    it('says when there is no Owner yet, also before the migrations', function () {
        $this->accounts->delete($this->accounts->create('other', '', 'another long password', Role::Owner));
        app(AccountStore::class)->delete($this->owner->id);

        $this->getJson('/shieldon/api/auth/session')->assertJson(['state' => 'guest', 'setup_required' => true]);

        Schema::drop('shieldon_users');
        $this->getJson('/shieldon/api/auth/session')->assertJson(['state' => 'guest', 'setup_required' => true]);
    });

    it('finds no one on a request without a session, and lets that no one do nothing', function () {
        $request = Request::create('/shieldon');

        expect(app(PanelAuth::class)->actor($request))->toBeNull()
            ->and(fn () => app(PanelAuth::class)->authorize($request, 'dashboard:view'))->toThrow(PermissionDenied::class, 'You do not have permission to do this.');
    });

    it('refuses a mode it does not know', function () {
        config()->set('shieldon.panel.auth', 'open');

        $this->withoutExceptionHandling();
        expect(fn () => $this->getJson('/shieldon/api/dashboard'))->toThrow(InvalidArgumentException::class, 'shieldon.panel.auth must be "shieldon" or "gate", "open" given.');
    });
});

describe('two-factor authentication', function () {
    beforeEach(function () {
        $this->twoFactor = app(TwoFactor::class);
        $this->secret = $this->twoFactor->begin($this->owner)['secret'];
        $this->codes = $this->twoFactor->confirm($this->owner, Totp::code($this->secret, Carbon::now()->getTimestamp() - 30));
        $this->owner = $this->accounts->find($this->owner->id);
    });

    it('asks for a code after the password, and signs in with it once', function () {
        $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])
            ->assertOk()
            ->assertJson(['state' => 'two_factor', 'user' => null, 'permissions' => []]);

        $this->getJson('/shieldon/api/dashboard')->assertUnauthorized();
        $this->getJson('/shieldon/api/auth/session')->assertJson(['state' => 'two_factor']);

        $this->postJson('/shieldon/api/auth/two-factor', ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($this->secret, Carbon::now()->getTimestamp())])
            ->assertOk()
            ->assertJson(['state' => 'signed_in', 'user' => ['two_factor' => true]]);

        $this->getJson('/shieldon/api/dashboard')->assertOk();

        // The same code never works twice.
        $this->postJson('/shieldon/api/auth/logout');
        signIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($this->secret, Carbon::now()->getTimestamp())])->assertUnprocessable();
    });

    it('takes each recovery code once', function () {
        signIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => strtoupper($this->codes[0])])->assertOk()->assertJson(['state' => 'signed_in']);
        $this->postJson('/shieldon/api/auth/logout');

        signIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => $this->codes[0]])->assertUnprocessable();
        expect($this->twoFactor->recoveryLeft($this->owner))->toBe(9);
    });

    it('throttles code guesses', function () {
        signIn($this);

        foreach (range(1, LoginThrottle::CODES) as $ignored) {
            $this->postJson('/shieldon/api/auth/two-factor', ['code' => '000000'])->assertUnprocessable();
        }

        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($this->secret, Carbon::now()->getTimestamp())])->assertStatus(429);
    });

    it('throttles code guesses spread over many addresses', function () {
        $addresses = intdiv(LoginThrottle::CODES_PER_ACCOUNT, LoginThrottle::CODES);

        foreach (range(1, $addresses) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i]);
            signIn($this);

            foreach (range(1, LoginThrottle::CODES) as $ignored) {
                $this->postJson('/shieldon/api/auth/two-factor', ['code' => '000000'])->assertUnprocessable();
            }
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1']);
        signIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($this->secret, Carbon::now()->getTimestamp())])
            ->assertStatus(429)
            ->assertJson(['reason' => 'throttled']);

        Carbon::setTestNow(Carbon::now()->addSeconds(LoginThrottle::ACCOUNT_DECAY_SECONDS + 1));
        signIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($this->secret, Carbon::now()->getTimestamp())])->assertOk();
    });

    it('lets the password step expire', function () {
        signIn($this);
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CHALLENGE_SECONDS + 1));

        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($this->secret, Carbon::now()->getTimestamp())])
            ->assertUnauthorized()
            ->assertJson(['reason' => 'expired']);
        $this->getJson('/shieldon/api/auth/session')->assertJson(['state' => 'guest']);
    });

    it('treats a secret sealed with another key as no second factor', function () {
        app(AccountStore::class)->setTwoFactor($this->owner->id, ['secret' => 'not sealed'], Carbon::now()->getTimestamp());

        expect($this->twoFactor->verify($this->owner, Totp::code($this->secret, Carbon::now()->getTimestamp())))->toBeNull()
            ->and($this->twoFactor->confirm($this->accounts->find($this->owner->id)->twoFactor ? $this->owner : $this->owner, '000000'))->toBeNull();
    });
});

describe('a required second factor', function () {
    it('sends an account without one to set it up, and lets it do nothing else', function () {
        app(TwoFactorPolicy::class)->put([Role::Owner], Carbon::now()->getTimestamp());
        signIn($this);

        $this->getJson('/shieldon/api/auth/session')->assertJson(['state' => 'two_factor_setup', 'user' => ['username' => 'admin']]);
        $this->getJson('/shieldon/api/dashboard')
            ->assertForbidden()
            ->assertJson(['reason' => 'two_factor_setup']);
        // Pages load: the panel shows the setup screen.
        $this->get('/shieldon/rules')->assertOk();

        $secret = $this->postJson('/shieldon/api/account/two-factor')->assertOk()->json('secret');
        $this->postJson('/shieldon/api/account/two-factor/confirm', ['code' => Totp::code($secret, Carbon::now()->getTimestamp())])
            ->assertOk()
            ->assertJsonCount(10, 'recovery_codes');

        $this->getJson('/shieldon/api/dashboard')->assertOk();
        $this->deleteJson('/shieldon/api/account/two-factor')->assertUnprocessable()->assertJsonValidationErrors('two_factor');
    });
});

describe('sudo mode', function () {
    it('asks for the password again after 15 minutes, before a sensitive change', function () {
        signIn($this);
        $this->postJson('/shieldon/api/account/two-factor')->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));
        $this->getJson('/shieldon/api/dashboard')->assertOk();
        $this->postJson('/shieldon/api/account/two-factor')
            ->assertStatus(423)
            ->assertExactJson(['message' => 'Confirm your password to continue.', 'reason' => 'confirm']);

        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'wrong password!!'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertOk()->assertExactJson(['confirmed' => true]);
        $this->postJson('/shieldon/api/account/two-factor')->assertOk();
    });

    it('takes a code from the app as the confirmation too', function () {
        $twoFactor = app(TwoFactor::class);
        $secret = $twoFactor->begin($this->owner)['secret'];
        $twoFactor->confirm($this->owner, Totp::code($secret, Carbon::now()->getTimestamp() - 30));
        signIn($this);
        $this->postJson('/shieldon/api/auth/two-factor', ['code' => Totp::code($secret, Carbon::now()->getTimestamp())])->assertOk();

        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 31));
        $this->postJson('/shieldon/api/account/two-factor/recovery-codes')->assertStatus(423);
        $this->postJson('/shieldon/api/auth/confirm', ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/shieldon/api/auth/confirm', ['code' => Totp::code($secret, Carbon::now()->getTimestamp())])->assertOk();
        $this->postJson('/shieldon/api/account/two-factor/recovery-codes')->assertOk()->assertJsonCount(10, 'recovery_codes');
    });

    it('throttles confirmation guesses', function () {
        signIn($this);

        foreach (range(1, LoginThrottle::CODES) as $ignored) {
            $this->postJson('/shieldon/api/auth/confirm', ['password' => 'wrong password!!'])->assertUnprocessable();
        }

        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertStatus(429);
    });

    it('guards the edge credentials with their own permission and a confirmation', function () {
        $operator = $this->accounts->create('operator', '', 'operator long password', Role::Admin, null);
        signIn($this, 'operator', 'operator long password');

        $this->putJson('/shieldon/api/settings', ['values' => ['edge.providers.cloudflare.api_token' => 'secret-token'], 'forget' => []])->assertOk();
        $this->accounts->update($operator, '', Role::Operator, Permissions::of(['settings:view', 'settings:update']));

        $this->putJson('/shieldon/api/settings', ['values' => [], 'forget' => ['edge.providers.cloudflare.api_token']])
            ->assertForbidden()
            ->assertJson(['permission' => 'edge_credentials:update']);
        $this->putJson('/shieldon/api/settings', ['values' => ['filters.frequency.per_minute' => 30], 'forget' => []])->assertOk();

        // Without edge_credentials:view, the credentials are left out of the list.
        $keys = array_column($this->getJson('/shieldon/api/settings')->json('settings'), 'key');
        expect($keys)->not->toContain('edge.providers.cloudflare.api_token')->toContain('filters.frequency.per_minute');

        $this->accounts->update($operator, '', Role::Operator, Permissions::of(['settings:view', 'settings:update', 'edge_credentials:update']));
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));
        $this->putJson('/shieldon/api/settings', ['values' => ['edge.providers.cloudflare.api_token' => 'other'], 'forget' => []])->assertStatus(423);
    });
});

describe('permissions', function () {
    it('needs its permission for every endpoint', function (string $method, string $uri, string $permission) {
        $everything = Permissions::all()->without(AccessResource::Users)->toArray();
        $this->accounts->create('limited', '', 'limited long password', Role::Admin, Permissions::of(array_diff($everything, [$permission])));
        signIn($this, 'limited', 'limited long password');

        $this->json($method, $uri)->assertForbidden()->assertJson(['permission' => $permission]);
    })->with([
        ['GET', '/shieldon/api/dashboard', 'dashboard:view'],
        ['GET', '/shieldon/api/rules', 'rules:view'],
        ['GET', '/shieldon/api/rules/192.0.2.1', 'rules:view'],
        ['POST', '/shieldon/api/rules', 'rules:create'],
        ['PUT', '/shieldon/api/rules/192.0.2.1', 'rules:update'],
        ['DELETE', '/shieldon/api/rules/192.0.2.1', 'rules:delete'],
        ['GET', '/shieldon/api/logs', 'logs:view'],
        ['GET', '/shieldon/api/edge', 'edge:view'],
        ['POST', '/shieldon/api/edge/test/cloudflare', 'edge:test'],
        ['POST', '/shieldon/api/edge/sync', 'edge:sync'],
        ['GET', '/shieldon/api/edge/blocklist/cloudflare', 'edge:view'],
        ['POST', '/shieldon/api/edge/blocklist', 'edge:create'],
        ['POST', '/shieldon/api/edge/blocklist/remove', 'edge:delete'],
        ['GET', '/shieldon/api/edge/ranges', 'edge:view'],
        ['GET', '/shieldon/api/edge/ranges/cloudflare', 'edge:view'],
        ['GET', '/shieldon/api/edge/ranges/cloudflare/check', 'edge:view'],
        ['POST', '/shieldon/api/edge/ranges/cloudflare', 'edge:create'],
        ['DELETE', '/shieldon/api/edge/ranges/cloudflare', 'edge:delete'],
        ['POST', '/shieldon/api/edge/ranges/cloudflare/reset', 'edge:update'],
        ['POST', '/shieldon/api/edge/ranges/cloudflare/refresh', 'edge:update'],
        ['GET', '/shieldon/api/settings', 'settings:view'],
        ['PUT', '/shieldon/api/settings', 'settings:update'],
        ['POST', '/shieldon/api/logo', 'settings:update'],
        ['DELETE', '/shieldon/api/logo', 'settings:update'],
        ['GET', '/shieldon/api/users', 'users:view'],
        ['POST', '/shieldon/api/users', 'users:create'],
        ['PUT', '/shieldon/api/users/1', 'users:update'],
        ['PUT', '/shieldon/api/users/1/password', 'users:update'],
        ['DELETE', '/shieldon/api/users/1/two-factor', 'users:update'],
        ['DELETE', '/shieldon/api/users/1', 'users:delete'],
        ['PUT', '/shieldon/api/users/two-factor-policy', 'users:update'],
    ]);

    it('lets a Viewer read but change nothing', function () {
        $this->accounts->create('viewer', '', 'viewer long password', Role::Viewer);
        signIn($this, 'viewer', 'viewer long password');

        foreach (['/shieldon/api/dashboard', '/shieldon/api/rules', '/shieldon/api/logs', '/shieldon/api/edge', '/shieldon/api/settings'] as $uri) {
            $this->getJson($uri)->assertOk();
        }

        $this->postJson('/shieldon/api/rules', ['ip' => '192.0.2.1', 'type' => 'deny'])->assertForbidden();
        $this->putJson('/shieldon/api/settings', ['values' => [], 'forget' => []])->assertForbidden();
        $this->getJson('/shieldon/api/users')->assertForbidden();
    });
});

describe('gate mode', function () {
    beforeEach(function () {
        config()->set('shieldon.panel.auth', 'gate');
    });

    it('refuses everyone until the app defines the gate, in any environment', function () {
        app()->detectEnvironment(fn () => 'local');

        $this->actingAs(new GenericUser(['id' => 1]))->getJson('/shieldon/api/dashboard')->assertForbidden();
        expect(ClosedGate::callback()())->toBeFalse()
            ->and(ClosedGate::is(fn () => false))->toBeFalse()
            ->and(ClosedGate::is('strlen'))->toBeFalse();
    });

    it('grants every permission but the accounts\', or what each shieldon:* gate allows', function () {
        Gate::define('viewShieldon', fn (GenericUser $user): bool => true);
        Gate::define('shieldon:rules:delete', fn (GenericUser $user): bool => false);
        $user = new GenericUser(['id' => 1]);

        $this->actingAs($user)->getJson('/shieldon/api/auth/session')
            ->assertOk()
            ->assertJson(['mode' => 'gate', 'state' => 'signed_in', 'user' => null, 'setup_required' => false])
            ->assertJsonMissing(['users:view'])
            ->assertJsonMissing(['rules:delete']);

        $this->actingAs($user)->deleteJson('/shieldon/api/rules/192.0.2.1')->assertForbidden();
        $this->actingAs($user)->getJson('/shieldon/api/rules')->assertOk();
        // Sensitive changes are the app's to confirm.
        $this->actingAs($user)->putJson('/shieldon/api/settings', ['values' => ['edge.providers.cloudflare.api_token' => 'x'], 'forget' => []])->assertOk();
    });

    it('has no login page and no accounts', function (string $method, string $uri) {
        Gate::define('viewShieldon', fn (GenericUser $user): bool => true);

        $this->actingAs(new GenericUser(['id' => 1]))->json($method, $uri)->assertNotFound();
    })->with([
        ['GET', '/shieldon/login'],
        ['POST', '/shieldon/api/auth/login'],
        ['POST', '/shieldon/api/auth/two-factor'],
        ['POST', '/shieldon/api/auth/logout'],
        ['POST', '/shieldon/api/auth/confirm'],
        ['GET', '/shieldon/api/account'],
        ['GET', '/shieldon/api/users'],
    ]);

    it('says a guest is a guest', function () {
        $this->getJson('/shieldon/api/auth/session')->assertOk()->assertJson(['mode' => 'gate', 'state' => 'guest', 'setup_required' => false]);
    });
});

it('serves the panel shell with the sign-in mode to someone signed in', function () {
    signIn($this);
    (new Filesystem)->ensureDirectoryExists(public_path(PanelAssets::PUBLIC_PATH));

    $this->get('/shieldon/users')->assertOk()->assertSee('"auth":"shieldon"', false);
    $this->get('/shieldon/account')->assertOk();
});

it('serves the panel shell on the pages\' tabs, so a reload or a shared link opens them', function () {
    signIn($this);
    (new Filesystem)->ensureDirectoryExists(public_path(PanelAssets::PUBLIC_PATH));

    $this->get('/shieldon/edge/cloudflare')->assertOk();
    $this->get('/shieldon/edge/azure')->assertOk();
    $this->get('/shieldon/components/about')->assertOk();
    $this->get('/shieldon/components/nope')->assertNotFound();
});
