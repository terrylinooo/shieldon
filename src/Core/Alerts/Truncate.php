<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

/**
 * Shortens a message to a chat service's limit, ending it with "…".
 *
 * The limit counts characters, or UTF-16 code units for services that
 * count like JavaScript (Telegram), where an emoji counts twice. Text that
 * is not valid UTF-8 is cut by bytes.
 *
 * @internal
 */
final class Truncate
{
    /**
     * @param  int  $max  The limit; the senders' are in the thousands. Below three, text that is not UTF-8 comes out as "...".
     */
    public static function to(string $text, int $max, bool $utf16 = false): string
    {
        if (preg_match_all('/./su', $text, $matches) === false) {
            return strlen($text) <= $max ? $text : substr($text, 0, max(0, $max - 3)).'...';
        }

        $length = 0;
        $kept = '';

        foreach ($matches[0] as $char) {
            $length += $utf16 && strlen($char) === 4 ? 2 : 1;

            if ($length > $max) {
                return $kept.'…';
            }

            if ($length < $max) {
                $kept .= $char;
            }
        }

        return $text;
    }
}
