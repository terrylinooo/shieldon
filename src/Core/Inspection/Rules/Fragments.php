<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;

/**
 * Case-insensitive substring lists shared by the rules.
 *
 * @internal
 */
final class Fragments
{
    /**
     * @param  iterable<mixed>  $fragments
     * @return list<string>
     *
     * @throws InvalidArgumentException when a fragment is not a non-blank string.
     */
    public static function from(iterable $fragments, string $what): array
    {
        $list = [];

        foreach ($fragments as $fragment) {
            if (! is_string($fragment) || trim($fragment) === '') {
                throw new InvalidArgumentException(sprintf('Every %s fragment must be a non-blank string.', $what));
            }

            $list[] = $fragment;
        }

        return $list;
    }

    /**
     * The first fragment found in $subject, or null.
     *
     * @param  list<string>  $fragments
     */
    public static function find(string $subject, array $fragments): ?string
    {
        foreach ($fragments as $fragment) {
            if (stripos($subject, $fragment) !== false) {
                return $fragment;
            }
        }

        return null;
    }
}
