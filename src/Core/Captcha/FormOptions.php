<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

/**
 * How a CAPTCHA renders its form: the visitor's language, the page's
 * Content-Security-Policy nonce and the translated texts.
 *
 * Text keys: `image_label` (the label of the image CAPTCHA's field),
 * `image_alt` (its image's alternative text) and `noscript` (shown when a
 * CAPTCHA needs JavaScript and it is off). Missing keys fall back to English.
 */
final readonly class FormOptions
{
    /**
     * The language as a BCP 47 tag, such as "en" or "zh-TW".
     */
    public string $locale;

    /**
     * @param  string  $locale  A language tag such as "zh_TW" or "zh-TW"; anything else becomes "en".
     * @param  array<string, string>  $text
     */
    public function __construct(
        string $locale = 'en',
        public ?string $nonce = null,
        private array $text = [],
    ) {
        $locale = str_replace('_', '-', $locale);

        $this->locale = preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*\z/', $locale) === 1 ? $locale : 'en';
    }

    public function text(string $key, string $default): string
    {
        return $this->text[$key] ?? $default;
    }
}
