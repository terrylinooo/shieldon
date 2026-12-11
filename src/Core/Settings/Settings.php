<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use InvalidArgumentException;
use Shieldon\Core\Alerts\Secret;
use Shieldon\Core\Contracts\SecretBox;

/**
 * The settings in force: the static configuration with the stored
 * settings (SettingsRepository) layered over it, typed and validated.
 *
 * Every key of the schema holds a value of its type, whether it came from
 * the static configuration (where an environment string such as "60" is
 * read as 60) or from the store. Keys outside the schema are taken from
 * the static configuration as they are. Stored keys the schema does not
 * know, left by an older version or another app, are ignored.
 *
 * A stored value that fails its setting is refused with an exception
 * rather than skipped: UpdateSettings never stores one, so it means the
 * store was edited by hand, and falling back silently could weaken the
 * firewall without anyone noticing.
 */
final readonly class Settings
{
    /**
     * @param  array<array-key, mixed>  $values  The merged settings, nested by key segment.
     * @param  list<string>  $stored  The keys whose value comes from the store.
     * @param  string  $prefix  Put before keys in error messages, such as "shieldon.".
     */
    private function __construct(
        private array $values,
        private array $stored,
        private string $prefix,
    ) {}

    /**
     * @param  array<array-key, mixed>  $static  The static configuration, nested (rules => [ip => [...]]).
     * @param  array<string, mixed>  $stored  Stored settings by dotted key (SettingsRepository::all()).
     * @param  string  $prefix  Put before keys in error messages, such as "shieldon." for config/shieldon.php.
     *
     * @throws InvalidArgumentException when a value does not fit its setting.
     */
    public static function resolve(array $static, array $stored, SettingsSchema $schema, string $prefix = ''): self
    {
        $values = $static;
        $applied = [];

        foreach ($schema->all() as $key => $setting) {
            $name = $prefix === '' ? null : $prefix.$key;

            if (array_key_exists($key, $stored)) {
                $values = self::put($values, $key, $setting->normalize($stored[$key], $name === null ? null : sprintf('%s (stored)', $name)));
                $applied[] = $key;
            } elseif (self::find($static, $key, $found)) {
                $values = self::put($values, $key, $setting->normalize($found, $name));
            }
        }

        $settings = new self($values, $applied, $prefix);
        $schema->assertConsistent($settings->get(...));

        return $settings;
    }

    /**
     * A setting by dotted key, or $default when it is not set.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return self::find($this->values, $key, $value) ? $value : $default;
    }

    /**
     * The settings under a dotted key, for example "filters.frequency".
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException when the key holds something other than an array.
     */
    public function section(string $key): array
    {
        $value = $this->get($key, []);

        return is_array($value) ? $value : throw $this->invalid($key, 'an array');
    }

    /**
     * Every setting, nested.
     *
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    /**
     * Whether the value of a key comes from the store rather than the static configuration.
     */
    public function isStored(string $key): bool
    {
        return in_array($key, $this->stored, true);
    }

    /**
     * A credential (SettingType::Secret): the static value as it is, or
     * the stored one opened by $box, since UpdateSettings stores it
     * sealed. Null when it is not set.
     *
     * @throws UnreadableSecret when the stored value cannot be opened, or there is no $box to open it.
     * @throws InvalidArgumentException when the key holds something other than a string.
     */
    public function secret(string $key, ?SecretBox $box): ?Secret
    {
        $value = $this->get($key);

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw $this->invalid($key, 'a string or null');
        }

        if (! $this->isStored($key)) {
            return new Secret($value);
        }

        if ($box === null) {
            throw UnreadableSecret::noBox($key);
        }

        try {
            return new Secret($box->open($value));
        } catch (UnreadableSecret $e) {
            throw $e->forKey($key);
        }
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->get($key, $default);

        return is_bool($value) ? $value : throw $this->invalid($key, 'true or false');
    }

    public function int(string $key, int $default): int
    {
        $value = $this->get($key, $default);

        return is_int($value) ? $value : throw $this->invalid($key, 'an integer');
    }

    public function nullableInt(string $key, ?int $default = null): ?int
    {
        $value = $this->get($key, $default);

        return $value === null || is_int($value) ? $value : throw $this->invalid($key, 'an integer or null');
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $value = $this->get($key, []);

        if (! is_array($value) || ! array_is_list($value)) {
            throw $this->invalid($key, 'a list of strings');
        }

        return array_map(fn (mixed $item): string => is_string($item) ? $item : throw $this->invalid($key, 'a list of strings'), $value);
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function find(array $values, string $key, mixed &$found): bool
    {
        foreach (explode('.', $key) as $segment) {
            if (! is_array($values) || ! array_key_exists($segment, $values)) {
                return false;
            }

            $values = $values[$segment];
        }

        $found = $values;

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function put(array $values, string $key, mixed $value): array
    {
        $segments = explode('.', $key);
        $first = array_shift($segments);

        if ($segments === []) {
            $values[$first] = $value;

            return $values;
        }

        $inner = $values[$first] ?? [];
        $values[$first] = self::put(is_array($inner) ? $inner : [], implode('.', $segments), $value);

        return $values;
    }

    private function invalid(string $key, string $expected): InvalidArgumentException
    {
        return new InvalidArgumentException($this->prefix === ''
            ? sprintf('Setting "%s" must be %s.', $key, $expected)
            : sprintf('%s%s must be %s.', $this->prefix, $key, $expected));
    }
}
