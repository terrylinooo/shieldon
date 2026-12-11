<?php

declare(strict_types=1);

namespace Shieldon\Core\Auth;

use InvalidArgumentException;

/**
 * RFC 4648 base32, the alphabet authenticator apps read TOTP secrets in.
 * Encodes without padding; decodes either way, in any case, ignoring
 * spaces (as a secret typed by hand comes).
 */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $bytes): string
    {
        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';

        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    /**
     * @throws InvalidArgumentException when $text is not base32.
     */
    public static function decode(string $text): string
    {
        $text = rtrim(strtoupper(str_replace(' ', '', $text)), '=');

        if ($text === '' || strspn($text, self::ALPHABET) !== strlen($text)) {
            throw new InvalidArgumentException('Not a base32 string.');
        }

        $bits = '';

        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';

        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr((int) bindec($chunk));
            }
        }

        return $bytes;
    }
}
