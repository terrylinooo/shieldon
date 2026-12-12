<?php

declare(strict_types=1);

namespace Shieldon\Core\Components;

/**
 * Matches a string against a pattern where "*" stands for any run of
 * characters (none included), and every other character for itself.
 *
 * No regular expression is involved, so nothing backtracks: the first
 * and last pieces are compared in place, and each piece between the
 * stars is looked for once with strpos(), leftmost first, which is
 * correct for "*" alone. Each search is at worst O(n·m) for a subject
 * of n bytes and a piece of m, so a match is at worst O(n·p) for a
 * pattern of p bytes: with p at most Condition::MAX_VALUE (512) and a
 * path at most a few kilobytes long, a few million byte comparisons in
 * the very worst case, and one pass in practice.
 *
 * @internal
 */
final class Glob
{
    public static function matches(string $pattern, string $subject): bool
    {
        $pieces = explode('*', $pattern);

        if (count($pieces) === 1) {
            return $pattern === $subject;
        }

        $first = array_shift($pieces);
        $last = (string) array_pop($pieces);
        $end = strlen($subject) - strlen($last);

        if ($end < strlen($first) || ! str_starts_with($subject, $first) || ! str_ends_with($subject, $last)) {
            return false;
        }

        // The middle pieces must fit between the first piece and the last.
        $haystack = substr($subject, 0, $end);
        $position = strlen($first);

        foreach ($pieces as $piece) {
            if ($piece === '') {
                continue;
            }

            $found = strpos($haystack, $piece, $position);

            if ($found === false) {
                return false;
            }

            $position = $found + strlen($piece);
        }

        return true;
    }
}
