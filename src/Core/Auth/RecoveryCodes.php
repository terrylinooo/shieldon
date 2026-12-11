<?php

declare(strict_types=1);

namespace Shieldon\Core\Auth;

/**
 * Single-use codes that stand in for a lost authenticator: shown once,
 * kept only as SHA-256 hashes. Each is 10 characters from an alphabet
 * without look-alikes (about 49 bits), written "abcde-fghjk"; a slow hash
 * adds nothing at that length.
 */
final class RecoveryCodes
{
    public const COUNT = 10;

    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * @return list<string>
     */
    public static function generate(int $count = self::COUNT): array
    {
        $codes = [];

        while (count($codes) < $count) {
            $code = '';

            for ($i = 0; $i < 10; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            $codes[] = substr($code, 0, 5).'-'.substr($code, 5);
        }

        return $codes;
    }

    /**
     * The hash to store: the code without case, spaces or dashes.
     */
    public static function hash(string $code): string
    {
        return hash('sha256', strtolower(str_replace([' ', '-'], '', $code)));
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function hashAll(array $codes): array
    {
        return array_map(self::hash(...), $codes);
    }

    /**
     * The hashes left once $code is used, or null when $code is not one
     * of them.
     *
     * @param  list<string>  $hashes
     * @return list<string>|null
     */
    public static function redeem(array $hashes, string $code): ?array
    {
        $given = self::hash($code);
        $left = [];
        $found = false;

        foreach ($hashes as $hash) {
            if (! $found && hash_equals($hash, $given)) {
                $found = true;

                continue;
            }

            $left[] = $hash;
        }

        return $found ? $left : null;
    }
}
