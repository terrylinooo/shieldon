<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Translation\MessageSelector;
use Shieldon\Laravel\Enums\Locale;
use Shieldon\Laravel\Enums\TextDirection;

/**
 * The lines of resources/lang/{locale}/{file}.php, flattened to dot keys.
 *
 * @return array<string, string>
 */
function shippedLines(string $locale, string $file): array
{
    /** @var array<string, string> */
    return Arr::dot(require __DIR__.'/../../resources/lang/'.$locale.'/'.$file.'.php');
}

/**
 * The placeholders of a line (":app", ":count"), once each, sorted.
 *
 * @return list<string>
 */
function placeholdersOf(string $line): array
{
    preg_match_all('/:[a-z_]+/', $line, $matches);
    $names = array_values(array_unique($matches[0]));
    sort($names);

    return $names;
}

/**
 * How many plural forms Laravel's rule for $locale tells apart.
 */
function pluralForms(string $locale): int
{
    $selector = new MessageSelector;

    return max(array_map(static fn (int $n): int => $selector->getPluralIndex($locale, $n), range(0, 200))) + 1;
}

it('ships a directory for every locale, and no other', function () {
    $directories = array_map(basename(...), glob(__DIR__.'/../../resources/lang/*', GLOB_ONLYDIR) ?: []);

    expect($directories)->toEqualCanonicalizing(Locale::values());
});

it('has every line of English and nothing else, its placeholders kept', function (string $locale, string $file) {
    $english = shippedLines('en', $file);
    $lines = shippedLines($locale, $file);

    expect(array_keys($lines))->toBe(array_keys($english));

    foreach ($lines as $key => $line) {
        $forms = explode('|', $line);

        expect(trim($line))->not->toBe('', "{$locale}/{$file}: {$key}")
            // The last form, for most counts, names everything; a form
            // for 1 or 2 may say the number in words ("حظران").
            ->and(placeholdersOf((string) end($forms)))->toBe(placeholdersOf($english[$key]), "{$locale}/{$file}: {$key}")
            ->and(array_diff(placeholdersOf($line), placeholdersOf($english[$key])))->toBe([], "{$locale}/{$file}: {$key}");
    }
})->with(array_diff(Locale::values(), ['en']))->with(['pages', 'notifications', 'panel']);

it('has as many plural forms as Laravel\'s rule for the language tells apart', function (string $locale, string $file) {
    $english = shippedLines('en', $file);

    foreach (shippedLines($locale, $file) as $key => $line) {
        $expected = str_contains($english[$key], '|') ? pluralForms($locale) : 1;

        expect(count(explode('|', $line)))->toBe($expected, "{$locale}/{$file}: {$key}");
    }
})->with(Locale::values())->with(['pages', 'notifications']);

it('writes Arabic right to left and every other language it ships left to right', function () {
    foreach (Locale::cases() as $locale) {
        expect($locale->direction())->toBe($locale === Locale::Arabic ? TextDirection::RightToLeft : TextDirection::LeftToRight);
    }
});

it('tells the direction of a locale an app may set', function (string $locale, TextDirection $direction) {
    expect(TextDirection::of($locale))->toBe($direction);
})->with([
    ['ar', TextDirection::RightToLeft],
    ['ar_SA', TextDirection::RightToLeft],
    ['ar-u-nu-latn', TextDirection::RightToLeft],
    ['ar-1996', TextDirection::RightToLeft],
    ['he-IL', TextDirection::RightToLeft],
    ['fa', TextDirection::RightToLeft],
    ['ckb', TextDirection::RightToLeft],
    ['az-Arab', TextDirection::RightToLeft],
    ['ug_Latn', TextDirection::LeftToRight],
    ['en', TextDirection::LeftToRight],
    ['pt_BR', TextDirection::LeftToRight],
    ['zh-Hant-TW', TextDirection::LeftToRight],
    ['', TextDirection::LeftToRight],
]);
