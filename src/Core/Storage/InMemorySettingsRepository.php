<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use Shieldon\Core\Contracts\SettingsRepository;

/**
 * A SettingsRepository that lives in the current PHP process. Meant for
 * tests. Values are kept as JSON, like every other store, so they read back
 * exactly as a database would return them.
 */
final class InMemorySettingsRepository implements SettingsRepository
{
    /**
     * @var array<string, string> JSON values by key.
     */
    private array $values = [];

    public function all(): array
    {
        $values = array_map(SettingValues::decode(...), $this->values);
        ksort($values, SORT_STRING);

        return $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        SettingValues::assertKey($key);

        return array_key_exists($key, $this->values) ? SettingValues::decode($this->values[$key]) : $default;
    }

    public function put(array $values): void
    {
        $this->values = array_replace($this->values, SettingValues::encodeAll($values));
    }

    public function forget(string ...$keys): void
    {
        foreach (array_map(SettingValues::assertKey(...), $keys) as $key) {
            unset($this->values[$key]);
        }
    }
}
