<?php

declare(strict_types=1);

namespace Shieldon\Core\Auth;

use InvalidArgumentException;

/**
 * Time-based one-time passwords (RFC 6238 over RFC 4226 HOTP): 30-second
 * steps, 6 digits, HMAC-SHA-1, which every authenticator app reads.
 *
 * verify() accepts the step before and after the current one, for a
 * clock a little off, and only a step later than the last one used, so
 * a code cannot be replayed: store the step it returns.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    /** Steps accepted on either side of the current one. */
    public const WINDOW = 1;

    /** 160 bits, the length RFC 4226 recommends for SHA-1. */
    public const SECRET_BYTES = 20;

    /**
     * A new secret, base32 as authenticator apps take it.
     */
    public static function secret(): string
    {
        return Base32::encode(random_bytes(self::SECRET_BYTES));
    }

    public static function step(int $time): int
    {
        return intdiv($time, self::PERIOD);
    }

    /**
     * The code for $step from the raw key (RFC 4226 section 5.3).
     */
    public static function at(string $key, int $step, int $digits = self::DIGITS): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 10 ** $digits), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * The code for a base32 secret at a Unix time.
     *
     * @throws InvalidArgumentException when $secret is not base32.
     */
    public static function code(string $secret, int $time): string
    {
        return self::at(Base32::decode($secret), self::step($time));
    }

    /**
     * The step $code belongs to, within the window around $time and later
     * than $lastStep; null when it matches none. Spaces in the code are
     * ignored.
     *
     * @throws InvalidArgumentException when $secret is not base32.
     */
    public static function verify(string $secret, string $code, int $time, ?int $lastStep = null): ?int
    {
        $code = str_replace(' ', '', $code);

        if (preg_match('/^\d{'.self::DIGITS.'}$/', $code) !== 1) {
            return null;
        }

        $key = Base32::decode($secret);
        $current = self::step($time);
        $found = null;

        // Every step in the window is compared, so the time taken does not
        // say which one matched.
        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if (hash_equals(self::at($key, $step), $code) && ($lastStep === null || $step > $lastStep)) {
                $found ??= $step;
            }
        }

        return $found;
    }

    /**
     * The otpauth:// URI an authenticator app reads from a QR code. It
     * holds the secret: show it on the setup screen only, never log it.
     */
    public static function uri(string $secret, string $issuer, string $account): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?%s',
            rawurlencode($issuer),
            rawurlencode($account),
            http_build_query([
                'secret' => $secret,
                'issuer' => $issuer,
                'algorithm' => 'SHA1',
                'digits' => self::DIGITS,
                'period' => self::PERIOD,
            ], '', '&', PHP_QUERY_RFC3986),
        );
    }
}
