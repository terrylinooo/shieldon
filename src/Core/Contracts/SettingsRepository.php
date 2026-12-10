<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use InvalidArgumentException;

/**
 * Settings edited at run time, for example in the admin panel. They are
 * layered over the static configuration.
 *
 * Keys are a letter followed by up to 190 of `[A-Za-z0-9_.-]`, for example
 * `filters.frequency.per_minute`.
 * Values are null, booleans, integers, floats, strings or arrays of those;
 * a value reads back exactly as it was written. Storing null keeps the key
 * with a null value, which is not the same as forgetting it.
 */
interface SettingsRepository
{
    /**
     * Every stored setting, sorted by key.
     *
     * @return array<string, mixed>
     */
    public function all(): array;

    /**
     * One setting, or $default when the key is not stored.
     *
     * @throws InvalidArgumentException when the key is not valid.
     */
    public function get(string $key, mixed $default = null): mixed;

    /**
     * Store several settings at once: either all of them are written or,
     * when one fails, none.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws InvalidArgumentException when a key or a value is not valid.
     */
    public function put(array $values): void;

    /**
     * Remove settings. Forgetting a key that is not stored is not an error.
     *
     * @throws InvalidArgumentException when a key is not valid.
     */
    public function forget(string ...$keys): void;
}
