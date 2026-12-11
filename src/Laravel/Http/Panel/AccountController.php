<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\AccountException;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\LoginThrottle;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Enums\AuditEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * shieldon.panel.api.account.*: the signed-in account's own password and
 * second factor. The TOTP secret, its otpauth URI and the recovery codes
 * are in one answer each, and never again. The audit log records each
 * change (never the password, the secret or the codes).
 */
final readonly class AccountController
{
    public function __construct(
        private PanelAuth $auth,
        private Accounts $accounts,
        private TwoFactor $twoFactor,
        private TwoFactorPolicy $policy,
        private LoginThrottle $throttle,
        private Validation $validation,
        private AuditTrail $audit,
    ) {}

    /**
     * GET account
     */
    public function show(Request $request): JsonResponse
    {
        $account = $this->account($request);

        return new JsonResponse([
            'data' => Json::account($account),
            'two_factor' => [
                'enabled' => $account->twoFactor,
                'required' => $this->policy->requires($account),
                'recovery_left' => $account->twoFactor ? $this->twoFactor->recoveryLeft($account) : 0,
            ],
        ]);
    }

    /**
     * PUT account/password {current_password, password, password_confirmation}:
     * other sessions of the account end; this one stays signed in.
     */
    public function password(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $input = $this->validation->make($request->all(), [
            'current_password' => ['required', 'string', 'max:'.Accounts::MAX_PASSWORD],
            'password' => ['required', 'string', 'confirmed'],
        ])->validate();

        $wait = $this->throttle->codeWait($request, $account);

        if ($wait > 0) {
            return Json::tooMany($wait);
        }

        if (! $this->accounts->checkPassword($account, (string) $input['current_password'])) {
            $this->throttle->failedCode($request, $account);
            $this->audit->record($request, AuditEvent::ConfirmFailed, $account->username, after: ['with' => 'current_password']);

            throw ValidationException::withMessages(['current_password' => 'This password is not right.']);
        }

        $this->guard(fn () => $this->accounts->setPassword($account, (string) $input['password']));
        $this->auth->renew($request, $account);
        $this->audit->record($request, AuditEvent::PasswordChanged, $account->username);

        return new JsonResponse(['csrf_token' => $request->session()->token()]);
    }

    /**
     * POST account/two-factor: a new secret and its otpauth URI, to show
     * as a QR code; nothing changes until it is confirmed.
     */
    public function begin(Request $request): JsonResponse
    {
        $account = $this->account($request);

        return new JsonResponse($this->guard(fn (): array => $this->twoFactor->begin($account)));
    }

    /**
     * POST account/two-factor/confirm {code}: turns it on; the answer
     * holds the recovery codes.
     */
    public function confirm(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $input = $this->validation->make($request->all(), ['code' => ['required', 'string', 'max:32']])->validate();
        $wait = $this->throttle->codeWait($request, $account);

        if ($wait > 0) {
            return Json::tooMany($wait);
        }

        $codes = $this->twoFactor->confirm($account, (string) $input['code']);

        if ($codes === null) {
            $this->throttle->failedCode($request, $account);
            $this->audit->record($request, AuditEvent::TwoFactorSetupFailed, $account->username);

            throw ValidationException::withMessages(['code' => 'This code is not valid. Check the time on your phone, and scan the QR code again if it still fails.']);
        }

        $this->throttle->passedCode($request, $account);
        $this->audit->record($request, AuditEvent::TwoFactorEnabled, $account->username);

        return new JsonResponse(['recovery_codes' => $codes]);
    }

    /**
     * POST account/two-factor/recovery-codes: new codes in place of the old.
     */
    public function recoveryCodes(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $codes = $this->guard(fn (): array => $this->twoFactor->regenerate($account));
        $this->audit->record($request, AuditEvent::RecoveryCodesRegenerated, $account->username);

        return new JsonResponse(['recovery_codes' => $codes]);
    }

    /**
     * DELETE account/two-factor: refused while an Owner requires it of the role.
     */
    public function disable(Request $request): JsonResponse
    {
        $account = $this->account($request);

        if ($this->policy->requires($account)) {
            throw ValidationException::withMessages(['two_factor' => 'Two-factor authentication is required for your role.']);
        }

        $this->twoFactor->disable($account);
        $this->audit->record($request, AuditEvent::TwoFactorDisabled, $account->username);

        return new JsonResponse(null, 204);
    }

    private function account(Request $request): Account
    {
        return $this->auth->actor($request)->account ?? throw new NotFoundHttpException;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function guard(callable $change): mixed
    {
        try {
            return $change();
        } catch (AccountException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }
    }
}
