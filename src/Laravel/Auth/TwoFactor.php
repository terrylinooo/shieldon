<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Auth\RecoveryCodes;
use Shieldon\Core\Auth\Totp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Laravel\Enums\TwoFactorMethod;
use Shieldon\Laravel\Storage\AccountStore;

/**
 * An account's second factor: a TOTP secret sealed with APP_KEY (the
 * SecretBox), and ten single-use recovery codes kept as hashes.
 *
 * Setting it up takes two steps: begin() stores a new secret, not yet in
 * force, and hands back the secret and the otpauth URI for the QR code;
 * confirm() turns it on once a code from the app matches, and hands back
 * the recovery codes. Neither is stored or logged in clear anywhere else.
 */
final readonly class TwoFactor
{
    public function __construct(
        private AccountStore $store,
        private SecretBox $box,
        private Clock $clock,
        private string $issuer,
    ) {}

    /**
     * A new secret for $account, in force once confirmed. Replaces one
     * begun before; refused while one is in force.
     *
     * @return array{secret: string, uri: string}
     *
     * @throws AccountException when the account already has one.
     */
    public function begin(Account $account): array
    {
        if ($account->twoFactor) {
            throw new AccountException('two_factor', 'Two-factor authentication is already on: turn it off first.');
        }

        $secret = Totp::secret();

        $this->store->setTwoFactor($account->id, [
            'secret' => $this->box->seal($secret),
            'confirmed_at' => null,
            'recovery' => null,
            'last_step' => null,
        ], $this->now());

        return ['secret' => $secret, 'uri' => Totp::uri($secret, $this->issuer, $account->username)];
    }

    /**
     * Turn the secret begun on with a code from the app. The recovery
     * codes, or null when the code does not match (or nothing was begun).
     *
     * @return list<string>|null
     */
    public function confirm(Account $account, #[SensitiveParameter] string $code): ?array
    {
        $stored = $this->store->twoFactor($account->id);
        $secret = $this->open($stored['secret']);

        if ($account->twoFactor || $secret === null) {
            return null;
        }

        $step = Totp::verify($secret, $code, $this->now(), $stored['last_step']);

        if ($step === null) {
            return null;
        }

        $codes = RecoveryCodes::generate();

        $this->store->setTwoFactor($account->id, [
            'confirmed_at' => $this->now(),
            'recovery' => RecoveryCodes::hashAll($codes),
            'last_step' => $step,
        ], $this->now());

        return $codes;
    }

    /**
     * New recovery codes in place of the old ones.
     *
     * @return list<string>
     *
     * @throws AccountException when two-factor authentication is off.
     */
    public function regenerate(Account $account): array
    {
        if (! $account->twoFactor) {
            throw new AccountException('two_factor', 'Two-factor authentication is off.');
        }

        $codes = RecoveryCodes::generate();
        $this->store->setTwoFactor($account->id, ['recovery' => RecoveryCodes::hashAll($codes)], $this->now());

        return $codes;
    }

    /**
     * Turn it off and forget the secret and the codes.
     */
    public function disable(Account $account): void
    {
        $this->store->setTwoFactor($account->id, [
            'secret' => null,
            'confirmed_at' => null,
            'recovery' => null,
            'last_step' => null,
        ], $this->now());
    }

    /**
     * Whether $code is the app's current code, never used before, or one
     * of the recovery codes, which is then used up: which of the two it
     * matched, or null when it matched neither.
     */
    public function verify(Account $account, #[SensitiveParameter] string $code): ?TwoFactorMethod
    {
        $stored = $this->store->twoFactor($account->id);
        $secret = $this->open($stored['secret']);

        if (! $stored['confirmed'] || $secret === null) {
            return null;
        }

        $step = Totp::verify($secret, $code, $this->now(), $stored['last_step']);

        if ($step !== null) {
            return $this->store->useStep($account->id, $step) ? TwoFactorMethod::Totp : null;
        }

        $left = RecoveryCodes::redeem($stored['recovery'], $code);

        return $left !== null && $this->store->swapRecovery($account->id, $stored['recovery'], $left) ? TwoFactorMethod::RecoveryCode : null;
    }

    /**
     * How many recovery codes are left.
     */
    public function recoveryLeft(Account $account): int
    {
        return count($this->store->twoFactor($account->id)['recovery']);
    }

    private function open(?string $sealed): ?string
    {
        if ($sealed === null) {
            return null;
        }

        try {
            $secret = $this->box->open($sealed);
            Totp::code($secret, 0);

            return $secret;
        } catch (UnreadableSecret|InvalidArgumentException) {
            // Sealed with an older APP_KEY: reset the account's 2FA.
            return null;
        }
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
