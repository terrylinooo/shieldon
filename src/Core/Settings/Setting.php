<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use InvalidArgumentException;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Net\IpRange;
use Shieldon\Core\Storage\SettingValues;

/**
 * One editable setting: its key, its type and its bounds.
 *
 * normalize() turns a value from any source (a config file, an environment
 * string, a form) into the typed value, or refuses it, so a wrong value
 * fails where it is entered instead of weakening the firewall.
 */
final readonly class Setting
{
    private const MAX_STRING = 2048;

    private const MAX_ITEMS = 10_000;

    /** A service account's JSON key is a few kilobytes. */
    private const MAX_SECRET = 65_536;

    /**
     * @param  int|null  $min  The smallest integer allowed.
     * @param  int|null  $max  The largest integer allowed.
     * @param  string|null  $pattern  A regular expression every string must match.
     * @param  list<string>  $choices  The only strings allowed, when not empty; an admin panel offers them as options.
     *
     * @throws InvalidArgumentException when the key is not a valid setting key.
     */
    public function __construct(
        public string $key,
        public SettingType $type,
        public ?int $min = null,
        public ?int $max = null,
        public ?string $pattern = null,
        public array $choices = [],
        private ?string $name = null,
    ) {
        SettingValues::assertKey($key);
    }

    /**
     * The typed value.
     *
     * @param  string|null  $name  How error messages name the setting, such as "shieldon.filters.cookie.limit"; by default 'Setting "<key>"'.
     *
     * @throws InvalidSetting when the value does not fit the setting.
     */
    public function normalize(mixed $value, ?string $name = null): mixed
    {
        return (new self($this->key, $this->type, $this->min, $this->max, $this->pattern, $this->choices, $name))->typed($value);
    }

    private function typed(mixed $value): mixed
    {
        return match ($this->type) {
            SettingType::Bool => $this->bool($value),
            SettingType::Int => $this->int($value),
            SettingType::NullableInt => $value === null ? null : $this->int($value),
            SettingType::String => $this->string($value),
            SettingType::NullableString => $value === null || $value === '' ? null : $this->string($value),
            SettingType::Strings => $this->strings($value),
            SettingType::IpRanges => $this->ipRanges($value),
            SettingType::Names => $this->names($value),
            SettingType::Secret => $this->secret($value),
        };
    }

    private function bool(mixed $value): bool
    {
        if (is_string($value)) {
            $value = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        }

        return is_bool($value) ? $value : throw $this->invalid('true or false');
    }

    private function int(mixed $value): int
    {
        if (is_string($value) && preg_match('/^-?\d{1,18}\z/', $value) === 1) {
            $value = (int) $value;
        }

        if (! is_int($value)) {
            throw $this->invalid($this->type === SettingType::NullableInt ? 'an integer or null' : 'an integer');
        }

        if (($this->min !== null && $value < $this->min) || ($this->max !== null && $value > $this->max)) {
            throw new InvalidSetting(sprintf('%s must be %s, %d given.', $this->name(), $this->range(), $value), $this->key);
        }

        return $value;
    }

    private function string(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > self::MAX_STRING) {
            throw $this->invalid(sprintf('a string of at most %d bytes', self::MAX_STRING));
        }

        if (($this->pattern !== null && preg_match($this->pattern, $value) !== 1)
            || ($this->choices !== [] && ! in_array($value, $this->choices, true))) {
            throw new InvalidSetting(sprintf('%s does not accept "%s".', $this->name(), $value), $this->key);
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX_ITEMS) {
            throw $this->invalid('a list of strings');
        }

        return array_map($this->string(...), $value);
    }

    /**
     * @return list<string>
     */
    private function ipRanges(mixed $value): array
    {
        $ranges = $this->strings($value);

        foreach ($ranges as $range) {
            try {
                IpRange::parse($range);
            } catch (InvalidArgumentException $e) {
                throw new InvalidSetting(sprintf('%s: %s', $this->name(), $e->getMessage()), $this->key, $e);
            }
        }

        return $ranges;
    }

    /**
     * @return list<string>
     */
    private function names(mixed $value): array
    {
        $names = [];

        $items = match (true) {
            $value === null => [],
            is_string($value) => explode(',', $value),
            default => $value,
        };

        if (! is_array($items) || ! array_is_list($items) || count($items) > self::MAX_ITEMS) {
            throw $this->invalid('a list of names, or names separated by commas');
        }

        foreach ($items as $name) {
            if (! is_string($name) || strlen($name) > self::MAX_STRING) {
                throw $this->invalid('a list of names, or names separated by commas');
            }

            $name = strtolower(trim($name));

            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        if ($this->choices !== [] && ($unknown = array_diff($names, $this->choices)) !== []) {
            throw new InvalidSetting(sprintf('%s does not accept "%s".', $this->name(), implode('", "', $unknown)), $this->key);
        }

        return $names;
    }

    /**
     * The message never quotes the value: it is a credential.
     */
    private function secret(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) || strlen($value) > self::MAX_SECRET) {
            throw $this->invalid(sprintf('a string of at most %d bytes, or null', self::MAX_SECRET));
        }

        return $value;
    }

    private function range(): string
    {
        return match (true) {
            $this->min !== null && $this->max !== null => sprintf('between %d and %d', $this->min, $this->max),
            $this->min !== null => sprintf('at least %d', $this->min),
            default => sprintf('at most %d', $this->max),
        };
    }

    private function name(): string
    {
        return $this->name ?? sprintf('Setting "%s"', $this->key);
    }

    private function invalid(string $expected): InvalidSetting
    {
        return new InvalidSetting(sprintf('%s must be %s.', $this->name(), $expected), $this->key);
    }
}
