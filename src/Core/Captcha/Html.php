<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use LogicException;
use RuntimeException;

/**
 * Escaping for the HTML fragments the CAPTCHA drivers render.
 *
 * @internal
 */
final class Html
{
    /** The template of the inlined <script>. */
    private const INLINE = __DIR__.'/scripts/inline.js';

    /** The code every driver script shares. */
    private const LIB = __DIR__.'/scripts/challenge-form.js';

    /** @var array<string, string> The driver scripts read so far, by path. */
    private static array $scripts = [];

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

    /**
     * A driver's browser script, inlined in a <script> with the page's
     * nonce: no file for the browser to fetch, nothing for a CSP to allow
     * beyond the nonce, and no global names.
     *
     * $file sets module.exports.start(element, lib). scripts/inline.js
     * puts it and the shared scripts/challenge-form.js (lib) in module
     * scopes of their own and calls start() with the element just before
     * the <script>, once the page is parsed; render the driver's
     * container right before this. Each file is read once per process,
     * without its leading comment.
     *
     * @throws RuntimeException when a file cannot be read.
     * @throws LogicException when a file could end the <script> element early.
     */
    public static function script(string $file, ?string $nonce): string
    {
        $source = strtr(self::$scripts[self::INLINE] ??= self::read(self::INLINE), [
            '/* shieldon:lib */' => self::$scripts[self::LIB] ??= self::read(self::LIB),
            '/* shieldon:driver */' => self::$scripts[$file] ??= self::read($file),
        ]);

        return '<script'.self::nonce($nonce).'>'.$source.'</script>';
    }

    public static function noscript(FormOptions $options): string
    {
        return '<noscript><p>'.self::escape($options->text(
            'noscript', 'This check needs JavaScript. Please turn it on and reload the page.',
        )).'</p></noscript>';
    }

    private static function read(string $file): string
    {
        $source = is_file($file) ? file_get_contents($file) : false;

        if ($source === false) {
            throw new RuntimeException(sprintf('The CAPTCHA script "%s" cannot be read.', $file));
        }

        // The leading comment explains the file to its readers, not to the
        // browser: about 1.5 KB less on every challenge page.
        $source = (string) preg_replace('#\A\s*/\*.*?\*/\s*#s', '', $source, 1);

        // Inside <script>, the HTML parser ends the element at "</script"
        // and treats "<!--" specially; neither belongs in a driver script.
        if (stripos($source, '</script') !== false || str_contains($source, '<!--')) {
            throw new LogicException(sprintf('The CAPTCHA script "%s" must not contain "</script" or "<!--".', $file));
        }

        return $source;
    }
}
