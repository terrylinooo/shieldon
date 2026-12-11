<?php

declare(strict_types=1);

use Shieldon\Core\Auth\Base32;
use Shieldon\Core\Auth\RecoveryCodes;
use Shieldon\Core\Auth\Totp;

// RFC 6238 appendix B, SHA-1, with its seed "12345678901234567890".
it('matches the RFC 6238 test vectors', function (int $time, string $expected) {
    $key = '12345678901234567890';

    expect(Totp::at($key, Totp::step($time), 8))->toBe($expected)
        ->and(Totp::code(Base32::encode($key), $time))->toBe(substr($expected, -6));
})->with([
    [59, '94287082'],
    [1111111109, '07081804'],
    [1111111111, '14050471'],
    [1234567890, '89005924'],
    [2000000000, '69279037'],
    [20000000000, '65353130'],
]);

it('encodes and decodes base32 as RFC 4648 does', function (string $bytes, string $text) {
    expect(Base32::encode($bytes))->toBe($text)
        ->and(Base32::decode($text))->toBe($bytes)
        ->and(Base32::decode(strtolower($text).'===='))->toBe($bytes);
})->with([
    ['f', 'MY'],
    ['fo', 'MZXQ'],
    ['foo', 'MZXW6'],
    ['foob', 'MZXW6YQ'],
    ['fooba', 'MZXW6YTB'],
    ['foobar', 'MZXW6YTBOI'],
]);

it('refuses what is not base32', function (string $text) {
    expect(fn () => Base32::decode($text))->toThrow(InvalidArgumentException::class, 'Not a base32 string.');
})->with(['', '====', 'MZ1W', 'MZ!W']);

it('makes 160-bit secrets', function () {
    $secret = Totp::secret();

    expect($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and(strlen(Base32::decode($secret)))->toBe(20)
        ->and(Totp::secret())->not->toBe($secret);
});

it('accepts a code one step either side, and never one step again', function () {
    $secret = Base32::encode('12345678901234567890');
    $time = 1111111111;
    $step = Totp::step($time);

    expect(Totp::verify($secret, '050471', $time))->toBe($step)
        ->and(Totp::verify($secret, '050 471', $time))->toBe($step)
        ->and(Totp::verify($secret, Totp::code($secret, $time - 30), $time))->toBe($step - 1)
        ->and(Totp::verify($secret, Totp::code($secret, $time + 30), $time))->toBe($step + 1)
        ->and(Totp::verify($secret, Totp::code($secret, $time - 60), $time))->toBeNull()
        ->and(Totp::verify($secret, Totp::code($secret, $time + 60), $time))->toBeNull()
        // Replays: the step used last, or an earlier one, is refused.
        ->and(Totp::verify($secret, '050471', $time, $step))->toBeNull()
        ->and(Totp::verify($secret, Totp::code($secret, $time - 30), $time, $step - 1))->toBeNull()
        ->and(Totp::verify($secret, Totp::code($secret, $time + 30), $time, $step))->toBe($step + 1)
        ->and(Totp::verify($secret, '12345', $time))->toBeNull()
        ->and(Totp::verify($secret, 'abcdef', $time))->toBeNull()
        ->and(Totp::verify($secret, '0504711', $time))->toBeNull();
});

it('writes the otpauth URI authenticator apps read', function () {
    expect(Totp::uri('JBSWY3DPEHPK3PXP', 'Shieldon (Example)', 'admin@example'))
        ->toBe('otpauth://totp/Shieldon%20%28Example%29:admin%40example?secret=JBSWY3DPEHPK3PXP&issuer=Shieldon%20%28Example%29&algorithm=SHA1&digits=6&period=30');
});

it('makes single-use recovery codes kept as hashes', function () {
    $codes = RecoveryCodes::generate();
    $hashes = RecoveryCodes::hashAll($codes);

    expect($codes)->toHaveCount(10)
        ->and(array_unique($codes))->toHaveCount(10)
        ->and($codes[0])->toMatch('/^[a-z2-9]{5}-[a-z2-9]{5}$/')
        ->and($hashes[0])->toBe(hash('sha256', str_replace('-', '', $codes[0])))
        ->and(RecoveryCodes::generate(3))->toHaveCount(3);

    $left = RecoveryCodes::redeem($hashes, strtoupper(str_replace('-', ' ', $codes[3])));

    expect($left)->toHaveCount(9)
        ->and(in_array($hashes[3], $left ?? [], true))->toBeFalse()
        ->and(RecoveryCodes::redeem($left ?? [], $codes[3]))->toBeNull()
        ->and(RecoveryCodes::redeem($hashes, 'aaaaa-aaaaa'))->toBeNull();
});
