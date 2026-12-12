<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\LoginThrottle;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Shieldon\Laravel\Enums\TwoFactorMethod;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * shieldon.panel.api.auth.*: signing in and out of the panel.
 *
 * A wrong username and a wrong password get the same answer, after the
 * same work, and count alike towards the throttle, so nothing says
 * whether an account exists. Passwords and codes are never logged.
 *
 * The audit log records every sign-in and sudo confirmation (with the
 * second factor used, and the recovery codes left after one of those),
 * every failed password or code (with the username tried, for a
 * password) and every sign-out.
 */
final readonly class AuthController
{
    public function __construct(
        private PanelAuth $auth,
        private Accounts $accounts,
        private TwoFactor $twoFactor,
        private LoginThrottle $throttle,
        private Validation $validation,
        private AuditTrail $audit,
    ) {}

    /**
     * GET auth/session: who is signed in, and what they may do.
     */
    public function session(Request $request): JsonResponse
    {
        return new JsonResponse($this->state($request));
    }

    /**
     * POST auth/login {username, password}
     */
    public function login(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->all(), [
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:'.Accounts::MAX_PASSWORD],
        ])->validate();

        /** @var string $username */
        $username = $input['username'];
        $wait = $this->throttle->passwordWait($request, $username);

        if ($wait > 0) {
            return Json::tooMany($wait);
        }

        $account = $this->accounts->attempt($username, (string) $input['password']);

        if ($account === null) {
            $this->throttle->failedPassword($request, $username);
            $this->audit->recordAs(AuditActor::guest(), $request, AuditEvent::LoginFailed, $username);

            throw ValidationException::withMessages(['username' => 'These credentials do not match an account.']);
        }

        $this->throttle->passed($request, $username);

        if ($account->twoFactor) {
            $this->auth->challenge($request, $account);
        } else {
            $this->auth->login($request, $account);
            $this->audit->recordAs(AuditActor::account($account), $request, AuditEvent::Login, $account->username, after: ['two_factor' => false]);
        }

        return new JsonResponse($this->state($request));
    }

    /**
     * POST auth/two-factor {code}: the second step, a code from the app or
     * a recovery code.
     */
    public function twoFactor(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->all(), ['code' => ['required', 'string', 'max:32']])->validate();
        $account = $this->auth->challenged($request);

        if ($account === null) {
            return new JsonResponse(['message' => 'Sign in again.', 'reason' => 'expired'], 401);
        }

        $wait = $this->throttle->codeWait($request, $account);

        if ($wait > 0) {
            return Json::tooMany($wait);
        }

        $method = $this->twoFactor->verify($account, (string) $input['code']);

        if ($method === null) {
            $this->throttle->failedCode($request, $account);
            $this->audit->recordAs(AuditActor::account($account), $request, AuditEvent::TwoFactorFailed, $account->username);

            throw ValidationException::withMessages(['code' => 'This code is not valid.']);
        }

        $this->throttle->passedCode($request, $account);
        $this->auth->login($request, $account);
        $this->audit->recordAs(AuditActor::account($account), $request, AuditEvent::Login, $account->username, after: ['two_factor' => true] + $this->used($account, $method));

        return new JsonResponse($this->state($request));
    }

    /**
     * POST auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        if ($this->auth->actor($request)?->account !== null) {
            $this->audit->record($request, AuditEvent::Logout);
        }

        $this->auth->logout($request);

        return new JsonResponse($this->state($request));
    }

    /**
     * POST auth/confirm {password} or {code}: sudo mode for 15 minutes.
     */
    public function confirm(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->all(), [
            'password' => ['required_without:code', 'string', 'max:'.Accounts::MAX_PASSWORD],
            'code' => ['required_without:password', 'string', 'max:32'],
        ])->validate();
        // Behind AuthorizePanel and RequireAccounts: one of the panel's accounts.
        $account = $this->auth->actor($request)->account ?? throw new AccessDeniedHttpException;
        $wait = $this->throttle->codeWait($request, $account);

        if ($wait > 0) {
            return Json::tooMany($wait);
        }

        $field = isset($input['password']) ? 'password' : 'code';
        $method = $field === 'code' ? $this->twoFactor->verify($account, (string) $input['code']) : null;
        $used = match (true) {
            $method !== null => $this->used($account, $method),
            $field === 'password' && $this->accounts->checkPassword($account, (string) $input['password']) => ['with' => 'password'],
            default => null,
        };

        if ($used === null) {
            $this->throttle->failedCode($request, $account);
            $this->audit->recordAs(AuditActor::account($account), $request, AuditEvent::ConfirmFailed, $account->username, after: ['with' => $field]);

            throw ValidationException::withMessages([$field => $field === 'password' ? 'This password is not right.' : 'This code is not valid.']);
        }

        $this->throttle->passedCode($request, $account);
        $this->auth->confirm($request);
        $this->audit->recordAs(AuditActor::account($account), $request, AuditEvent::Confirmed, $account->username, after: $used);

        return new JsonResponse(['confirmed' => true]);
    }

    /**
     * What the audit log keeps of a second factor that passed: which kind,
     * and after a recovery code how many are left, never the code itself.
     *
     * @return array{with: string, codes_left?: int}
     */
    private function used(Account $account, TwoFactorMethod $method): array
    {
        return $method === TwoFactorMethod::RecoveryCode
            ? ['with' => $method->value, 'codes_left' => $this->twoFactor->recoveryLeft($account)]
            : ['with' => $method->value];
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Request $request): array
    {
        $mode = $this->auth->mode();
        $actor = $this->auth->actor($request);
        $state = match (true) {
            $actor?->mustSetUpTwoFactor === true => 'two_factor_setup',
            $actor !== null => 'signed_in',
            $mode === PanelAuthMode::Shieldon && $request->hasSession() && $this->auth->challenged($request) !== null => 'two_factor',
            default => 'guest',
        };

        return [
            'mode' => $mode->value,
            'state' => $state,
            'user' => $actor?->account === null ? null : Json::account($actor->account),
            // Gate mode: the app's user, for the account menu.
            'app_user' => $mode === PanelAuthMode::Gate && $actor !== null ? $this->appUser($request) : null,
            'permissions' => $actor?->permissions->toArray() ?? [],
            // No Owner yet: the login page explains shieldon:admin create.
            'setup_required' => $mode === PanelAuthMode::Shieldon && $actor === null && ! $this->hasOwner(),
            'session_minutes' => $this->auth->sessionMinutes(),
            'csrf_token' => $request->hasSession() ? $request->session()->token() : null,
        ];
    }

    /**
     * The app's signed-in user as the account menu shows it: a name and,
     * under it, the e-mail address or username; null when the gate lets
     * in someone the app has not signed in.
     *
     * @return array{name: string, detail: string|null}|null
     */
    private function appUser(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $read = static function (string $attribute) use ($user): ?string {
            $value = data_get($user, $attribute);

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };
        $name = $read('name') ?? $read('username') ?? AuditActor::appUser($user)->name;
        $detail = $read('email') ?? $read('username');

        return ['name' => $name, 'detail' => $detail === $name ? null : $detail];
    }

    private function hasOwner(): bool
    {
        try {
            return $this->accounts->hasOwner();
        } catch (Throwable) {
            // The users table is missing: the same advice, run the migrations first.
            return false;
        }
    }
}
