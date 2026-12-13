<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Which way a language's text runs, for the dir attribute of the
 * visitor pages and the panel.
 */
enum TextDirection: string
{
    case LeftToRight = 'ltr';
    case RightToLeft = 'rtl';

    /**
     * The languages written right to left, by ISO 639 code: Arabic, which
     * the package ships, and the others an app may add translations for
     * (Persian, Hebrew, Urdu, Pashto, Sindhi, Kurdish (Sorani), Uyghur,
     * Yiddish, Dhivehi).
     */
    private const RIGHT_TO_LEFT = ['ar', 'fa', 'he', 'iw', 'ur', 'ps', 'sd', 'ckb', 'ug', 'yi', 'dv'];

    /**
     * The direction of any locale an app may set: "ar", "ar_SA", "he-IL",
     * "fa_IR"; a script subtag decides when there is one ("az-Arab" is
     * right to left, "ug-Latn" left to right).
     */
    public static function of(string $locale): self
    {
        $subtags = explode('-', strtolower(str_replace('_', '-', $locale)));
        $script = null;

        foreach (array_slice($subtags, 1) as $subtag) {
            // Extensions (-u-nu-latn, -x-...) start with a one-letter singleton;
            // script subtags always come before them and are four ASCII letters.
            if (strlen($subtag) === 1) {
                break;
            }

            if (strlen($subtag) === 4 && ctype_alpha($subtag)) {
                $script = $subtag;
                break;
            }
        }

        if ($script !== null) {
            return in_array($script, ['arab', 'hebr', 'thaa', 'syrc', 'nkoo', 'adlm', 'rohg'], true) ? self::RightToLeft : self::LeftToRight;
        }

        return in_array($subtags[0], self::RIGHT_TO_LEFT, true) ? self::RightToLeft : self::LeftToRight;
    }
}
