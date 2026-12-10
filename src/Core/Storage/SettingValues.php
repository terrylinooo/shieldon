<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use InvalidArgumentException;
use JsonException;

/**
 * Validation and encoding shared by the SettingsRepository implementations.
 *
 * Values are stored as JSON. Zero fractions are kept, so 1.0 reads back as
 * a float, and arrays read back as arrays.
 *
 * Public API for store implementations (Shieldon's own and third-party
 * ones), covered by semantic versioning.
 */
final class SettingValues
{
    private const KEY = '/^[A-Za-z][A-Za-z0-9_.-]{0,190}\z/';

    private const MAX_DEPTH = 32;

    /**
     * @throws InvalidArgumentException when the key is not valid.
     */
    public static function assertKey(mixed $key): string
    {
        if (! is_string($key) || preg_match(self::KEY, $key) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'A setting key must be a letter followed by up to 190 of [A-Za-z0-9_.-], %s given.',
                is_string($key) ? '"'.$key.'"' : get_debug_type($key),
            ));
        }

        return $key;
    }

    /**
     * Validate every key and value of a put() call.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string> The JSON of each value, by key.
     *
     * @throws InvalidArgumentException when a key or a value is not valid.
     */
    public static function encodeAll(array $values): array
    {
        $encoded = [];

        foreach ($values as $key => $value) {
            $encoded[self::assertKey($key)] = self::encode($key, $value);
        }

        return $encoded;
    }

    public static function decode(string $json): mixed
    {
        try {
            return json_decode($json, true, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    private static function encode(string $key, mixed $value): string
    {
        self::assertValue($key, $value, 0);

        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $e) {
            throw new InvalidArgumentException(sprintf('Setting "%s" cannot be stored: %s.', $key, $e->getMessage()), 0, $e);
        }
    }

    private static function assertValue(string $key, mixed $value, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException(sprintf('Setting "%s" is nested too deeply.', $key));
        }

        if (is_float($value) && ! is_finite($value)) {
            throw new InvalidArgumentException(sprintf('Setting "%s" must be a finite number.', $key));
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                self::assertValue($key, $item, $depth + 1);
            }

            return;
        }

        if ($value !== null && ! is_scalar($value)) {
            throw new InvalidArgumentException(sprintf(
                'Setting "%s" must be null, a scalar or an array, %s given.', $key, get_debug_type($value),
            ));
        }
    }
}
