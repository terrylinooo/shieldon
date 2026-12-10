<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Support;

use Illuminate\Contracts\Config\Repository as Config;
use InvalidArgumentException;
use Shieldon\Core\Settings\Settings;

/**
 * Typed access to one section of config/shieldon.php.
 *
 * A wrong type fails with the full config key in the message instead of
 * being coerced, so a typo in the config cannot silently weaken the
 * firewall. Missing keys fall back to the given default.
 */
final readonly class Options
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    public function __construct(private string $path, private array $values) {}

    public static function from(Config $config, string $section): self
    {
        $path = 'shieldon.'.$section;
        $values = $config->get($path, []);

        if (! is_array($values)) {
            throw new InvalidArgumentException(sprintf('%s must be an array.', $path));
        }

        return new self($path, $values);
    }

    /**
     * The top level of config/shieldon.php, for options outside a section.
     */
    public static function root(Config $config): self
    {
        $values = $config->get('shieldon', []);

        return new self('shieldon', is_array($values) ? $values : []);
    }

    /**
     * A section of the settings in force (config/shieldon.php with the
     * stored settings over it), or their top level.
     */
    public static function of(Settings $settings, ?string $section = null): self
    {
        return $section === null
            ? new self('shieldon', $settings->all())
            : new self('shieldon.'.$section, $settings->section($section));
    }

    public function section(string $key): self
    {
        $value = $this->values[$key] ?? [];

        if (! is_array($value)) {
            throw $this->invalid($key, 'an array');
        }

        return new self($this->path.'.'.$key, $value);
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $value = $this->values[$key] ?? [];

        if (! is_array($value) || ! array_is_list($value)) {
            throw $this->invalid($key, 'a list of strings');
        }

        $strings = [];

        foreach ($value as $item) {
            if (! is_string($item)) {
                throw $this->invalid($key, 'a list of strings');
            }

            $strings[] = $item;
        }

        return $strings;
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->values[$key] ?? $default;

        if (is_string($value)) {
            $value = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        }

        if (! is_bool($value)) {
            throw $this->invalid($key, 'true or false');
        }

        return $value;
    }

    public function int(string $key, int $default): int
    {
        return $this->nullableInt($key, $default) ?? throw $this->invalid($key, 'an integer');
    }

    public function nullableInt(string $key, ?int $default = null): ?int
    {
        $value = array_key_exists($key, $this->values) ? $this->values[$key] : $default;

        if ($value === null || is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+\z/', $value) === 1) {
            return (int) $value;
        }

        throw $this->invalid($key, 'an integer or null');
    }

    public function string(string $key, string $default): string
    {
        $value = $this->values[$key] ?? $default;

        if (! is_string($value)) {
            throw $this->invalid($key, 'a string');
        }

        return $value;
    }

    public function float(string $key, float $default): float
    {
        $value = $this->values[$key] ?? $default;

        if (is_string($value) && is_numeric($value)) {
            $value = (float) $value;
        }

        if (! is_float($value) && ! is_int($value)) {
            throw $this->invalid($key, 'a number');
        }

        return (float) $value;
    }

    public function nullableString(string $key, ?string $default = null): ?string
    {
        $value = array_key_exists($key, $this->values) ? $this->values[$key] : $default;

        if ($value !== null && ! is_string($value)) {
            throw $this->invalid($key, 'a string or null');
        }

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    private function invalid(string $key, string $expected): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('%s.%s must be %s.', $this->path, $key, $expected));
    }
}
