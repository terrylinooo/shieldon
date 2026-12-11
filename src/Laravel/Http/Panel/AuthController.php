<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\LoginThrottle;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * shieldon.panel.api.auth.*: signing in and out of the panel.
 *
 * A wrong username and a wrong password get the same answer, after the
 * same work, and count alike towards the throttle, so nothing says
 * whether an account exists. Passwords and codes are never logged.
 */
final readonly class AuthController
{
    public function __construct(
        private PanelAuth $auth,
        private Accounts $accounts,
        private TwoFactor $twoFactor,
        private LoginThrottle $throttle,
        private Validation $validation,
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
            return self::tooMany($wait);
        }

        $account = $this->accounts->attempt($username, (string) $input['password']);

        if ($account === null) {
            $this->throttle->failedPassword($request, $username);

            throw ValidationException::withMessages(['username' => 'These credentials do not match an account.']);
        }

        $this->throttle->passed($request, $username);

        if ($account->twoFactor) {
            $this->auth->challenge($request, $account);
        } else {
            $this->auth->login($request, $account);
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
            return self::tooMany($wait);
        }

        if (! $this->twoFactor->verify($account, (string) $input['code'])) {
            $this->throttle->failedCode($request, $account);

            throw ValidationException::withMessages(['code' => 'This code is not valid.']);
        }

        $this->throttle->passedCode($request, $account);
        $this->auth->login($request, $account);

        return new JsonResponse($this->state($request));
    }

    /**
     * POST auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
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
        $account = $this->auth->actor($request)?->account ?? throw new AccessDeniedHttpException;
        $wait = $this->throttle->codeWait($request, $account);

        if ($wait > 0) {
            return self::tooMany($wait);
        }

        $field = isset($input['password']) ? 'password' : 'code';
        $ok = $field === 'password'
            ? $this->accounts->checkPassword($account, (string) $input['password'])
            : $this->twoFactor->verify($account, (string) $input['code']);

        if (! $ok) {
            $this->throttle->failedCode($request, $account);

            throw ValidationException::withMessages([$field => $field === 'password' ? 'This password is not right.' : 'This code is not valid.']);
        }

        $this->throttle->passedCode($request, $account);
        $this->auth->confirm($request);

        return new JsonResponse(['confirmed' => true]);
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
            'permissions' => $actor?->permissions->toArray() ?? [],
            // No Owner yet: the login page explains shieldon:admin create.
            'setup_required' => $mode === PanelAuthMode::Shieldon && $actor === null && ! $this->hasOwner(),
            'session_minutes' => $this->auth->sessionMinutes(),
            'csrf_token' => $request->hasSession() ? $request->session()->token() : null,
        ];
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

    private static function tooMany(int $seconds): JsonResponse
    {
        return new JsonResponse([
            'message' => sprintf('Too many attempts. Try again in %d seconds.', $seconds),
            'reason' => 'throttled',
            'retry_after' => $seconds,
        ], 429, ['Retry-After' => (string) $seconds]);
    }
}
