<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * The languages the package ships translations for, by Laravel locale:
 * the names of resources/lang/{locale}, which the panel's dictionaries
 * (resources/panel/src/i18n) and the API docs' translations share.
 *
 * Brazilian Portuguese is "pt_BR", as Laravel and laravel-lang name it
 * (they keep "pt" for European Portuguese); an app on "pt" gets English
 * pages and alerts unless it copies the published lang/vendor/shieldon/pt_BR
 * to pt, while the panel takes "pt" for "pt_BR" by itself.
 */
enum Locale: string
{
    case English = 'en';
    case TraditionalChinese = 'zh_TW';
    case SimplifiedChinese = 'zh_CN';
    case Japanese = 'ja';
    case Korean = 'ko';
    case French = 'fr';
    case German = 'de';
    case Spanish = 'es';
    case BrazilianPortuguese = 'pt_BR';
    case Italian = 'it';
    case Russian = 'ru';
    case Turkish = 'tr';
    case Vietnamese = 'vi';
    case Indonesian = 'id';
    case Arabic = 'ar';

    /**
     * The locales, as strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $locale): string => $locale->value, self::cases());
    }

    public function direction(): TextDirection
    {
        return TextDirection::of($this->value);
    }
}
