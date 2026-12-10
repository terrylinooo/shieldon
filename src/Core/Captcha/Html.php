<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

/**
 * Escaping for the HTML fragments the CAPTCHA drivers render.
 *
 * @internal
 */
final class Html
{
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * A nonce attribute with a leading space, or nothing.
     */
    public static function nonce(?string $nonce): string
    {
        return $nonce === null || $nonce === '' ? '' : ' nonce="'.self::escape($nonce).'"';
    }

    /**
     * A JavaScript literal that is safe inside a <script> element.
     */
    public static function js(string $value): string
    {
        return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public static function noscript(FormOptions $options): string
    {
        return '<noscript><p>'.self::escape($options->text(
            'noscript', 'This check needs JavaScript. Please turn it on and reload the page.',
        )).'</p></noscript>';
    }
}
