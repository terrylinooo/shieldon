<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use InvalidArgumentException;
use JsonException;
use Shieldon\Core\Net\IpAddress;

/**
 * Checks and encodings the EdgeStateRepository implementations share, so
 * every store keeps the same values.
 *
 * @internal
 */
final class EdgeStateValues
{
    /**
     * The longest provider name kept.
     */
    public const MAX_NAME = 64;

    /**
     * Rows read or written per statement.
     */
    public const CHUNK = 500;

    /**
     * @throws InvalidArgumentException when $name is empty or longer than MAX_NAME.
     */
    public static function assertName(string $name): string
    {
        if ($name === '' || strlen($name) > self::MAX_NAME) {
            throw new InvalidArgumentException(sprintf('An edge provider\'s name must be 1 to %d bytes long to be recorded.', self::MAX_NAME));
        }

        return $name;
    }

    /**
     * $search as entries() compares it: lower case and trimmed, a whole
     * address in its canonical form, or null when it holds a character no
     * canonical CIDR has (so it matches nothing; LIKE wildcards never get
     * through).
     */
    public static function search(string $search): ?string
    {
        $search = strtolower(trim($search));
        $search = IpAddress::canonical($search) ?? $search;

        return preg_match('~^[0-9a-f:./]*\z~', $search) === 1 ? $search : null;
    }

    /**
     * @param  array<string, int>  $excluded
     */
    public static function encodeExcluded(array $excluded): string
    {
        ksort($excluded, SORT_STRING);

        return json_encode((object) $excluded, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, int>
     */
    public static function decodeExcluded(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        $excluded = [];

        foreach (is_array($decoded) ? $decoded : [] as $why => $count) {
            if (is_string($why) && is_int($count)) {
                $excluded[$why] = $count;
            }
        }

        return $excluded;
    }

    /**
     * What to delete from and add to $stored to make it $held.
     *
     * @param  list<string>  $stored
     * @param  list<string>  $held
     * @return array{list<string>, list<string>} [to delete, to insert]
     */
    public static function diff(array $stored, array $held): array
    {
        $stored = array_fill_keys($stored, true);
        $held = array_fill_keys($held, true);

        return [
            array_map('strval', array_keys(array_diff_key($stored, $held))),
            array_map('strval', array_keys(array_diff_key($held, $stored))),
        ];
    }

    /**
     * $holders with each list sorted and the CIDRs sorted.
     *
     * @param  array<string, list<string>>  $holders
     * @return array<string, list<string>>
     */
    public static function sorted(array $holders): array
    {
        foreach ($holders as &$names) {
            sort($names, SORT_STRING);
        }

        ksort($holders, SORT_STRING);

        return $holders;
    }
}
