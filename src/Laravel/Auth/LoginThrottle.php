<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;

/**
 * Slows down password and code guessing on the panel's login.
 *
 * Passwords are counted per username and address, and per address; an
 * unknown username counts the same as a known one, so the answers never
 * say whether an account exists. Codes (and the password given again
 * in sudo mode) are counted per account and address, and per account
 * from every address together, so someone who knows the password cannot
 * spread code guesses over many addresses. A success clears the
 * username's count, not the address's, and a right code clears the
 * account's counts.
 */
final readonly class LoginThrottle
{
    public const PER_USERNAME = 5;

    public const PER_ADDRESS = 20;

    public const CODES = 5;

    /** Wrong codes an account may get from all addresses together... */
    public const CODES_PER_ACCOUNT = 15;

    /** ...within this time. */
    public const ACCOUNT_DECAY_SECONDS = 900;

    public const DECAY_SECONDS = 60;

    public function __construct(private RateLimiter $limiter) {}

    /**
     * Seconds to wait before the next password attempt, or 0.
     */
    public function passwordWait(Request $request, string $username): int
    {
        foreach ([[$this->userKey($request, $username), self::PER_USERNAME], [$this->addressKey($request), self::PER_ADDRESS]] as [$key, $max]) {
            if ($this->limiter->tooManyAttempts($key, $max)) {
                return max(1, $this->limiter->availableIn($key));
            }
        }

        return 0;
    }

    public function failedPassword(Request $request, string $username): void
    {
        $this->limiter->hit($this->userKey($request, $username), self::DECAY_SECONDS);
        $this->limiter->hit($this->addressKey($request), self::DECAY_SECONDS);
    }

    public function passed(Request $request, string $username): void
    {
        $this->limiter->clear($this->userKey($request, $username));
    }

    /**
     * Seconds to wait before the next code attempt, or 0.
     */
    public function codeWait(Request $request, Account $account): int
    {
        foreach ([[$this->accountKey($account), self::CODES_PER_ACCOUNT], [$this->codeKey($request, $account), self::CODES]] as [$key, $max]) {
            if ($this->limiter->tooManyAttempts($key, $max)) {
                return max(1, $this->limiter->availableIn($key));
            }
        }

        return 0;
    }

    public function failedCode(Request $request, Account $account): void
    {
        $this->limiter->hit($this->codeKey($request, $account), self::DECAY_SECONDS);
        $this->limiter->hit($this->accountKey($account), self::ACCOUNT_DECAY_SECONDS);
    }

    public function passedCode(Request $request, Account $account): void
    {
        $this->limiter->clear($this->codeKey($request, $account));
        $this->limiter->clear($this->accountKey($account));
    }

    private function userKey(Request $request, string $username): string
    {
        return 'shieldon-login:'.hash('sha256', mb_strtolower(trim($username)).'|'.$request->ip());
    }

    private function addressKey(Request $request): string
    {
        return 'shieldon-login-ip:'.hash('sha256', (string) $request->ip());
    }

    private function accountKey(Account $account): string
    {
        return 'shieldon-login-account:'.$account->id;
    }

    private function codeKey(Request $request, Account $account): string
    {
        return 'shieldon-login-code:'.hash('sha256', $account->id.'|'.$request->ip());
    }
}
