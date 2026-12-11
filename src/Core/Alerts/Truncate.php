<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

/**
 * Shortens a message to a chat service's limit, counted in characters.
 *
 * @internal
 */
final class Truncate
{
    public static function to(string $text, int $max): string
    {
        if (strlen($text) <= $max || preg_match('/^.{0,'.$max.'}$/su', $text) === 1) {
            return $text;
        }

        // Not valid UTF-8: count bytes instead.
        if (preg_match('/^.{0,'.($max - 1).'}/su', $text, $match) !== 1) {
            return substr($text, 0, $max - 3).'...';
        }

        return $match[0].'…';
    }
}
