<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use InvalidArgumentException;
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

    /**
     * @param  int|null  $min  The smallest integer allowed.
     * @param  int|null  $max  The largest integer allowed.
     * @param  string|null  $pattern  A regular expression every string must match.
     *
     * @throws InvalidArgumentException when the key is not a valid setting key.
     */
    public function __construct(
        public string $key,
        public SettingType $type,
        public ?int $min = null,
        public ?int $max = null,
        public ?string $pattern = null,
    ) {
        SettingValues::assertKey($key);
    }

    /**
     * The typed value.
     *
     * @throws InvalidArgumentException when the value does not fit the setting.
     */
    public function normalize(mixed $value): mixed
    {
        return match ($this->type) {
            SettingType::Bool => $this->bool($value),
            SettingType::Int => $this->int($value),
            SettingType::NullableInt => $value === null ? null : $this->int($value),
            SettingType::String => $this->string($value),
            SettingType::NullableString => $value === null || $value === '' ? null : $this->string($value),
            SettingType::Strings => $this->strings($value),
            SettingType::IpRanges => $this->ipRanges($value),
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
            throw new InvalidArgumentException(sprintf(
                'Setting "%s" must be %s, %d given.', $this->key, $this->range(), $value,
            ));
        }

        return $value;
    }

    private function string(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > self::MAX_STRING) {
            throw $this->invalid(sprintf('a string of at most %d bytes', self::MAX_STRING));
        }

        if ($this->pattern !== null && preg_match($this->pattern, $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Setting "%s" does not accept "%s".', $this->key, $value));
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
            } catch (InvalidArgumentException) {
                throw new InvalidArgumentException(sprintf(
                    'Setting "%s" must list IP addresses or CIDR ranges, "%s" is neither.', $this->key, $range,
                ));
            }
        }

        return $ranges;
    }

    private function range(): string
    {
        return match (true) {
            $this->min !== null && $this->max !== null => sprintf('between %d and %d', $this->min, $this->max),
            $this->min !== null => sprintf('at least %d', $this->min),
            default => sprintf('at most %d', $this->max),
        };
    }

    private function invalid(string $expected): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('Setting "%s" must be %s.', $this->key, $expected));
    }
}
