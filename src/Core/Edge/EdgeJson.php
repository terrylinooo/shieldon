<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

/**
 * Reading and writing the JSON the edge providers speak.
 *
 * @internal
 */
final class EdgeJson
{
    /**
     * The value at $keys in a decoded answer, or null.
     *
     * @param  array<array-key, mixed>  $json
     */
    public static function dig(array $json, string ...$keys): mixed
    {
        $value = $json;

        foreach ($keys as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }

    /**
     * $value as JSON, slashes unescaped.
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The strings of a JSON list, or null when $value is not a list of strings.
     *
     * @return list<string>|null
     */
    public static function strings(mixed $value): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        foreach ($value as $item) {
            if (! is_string($item)) {
                return null;
            }
        }

        /** @var list<string> $value */
        return $value;
    }
}
