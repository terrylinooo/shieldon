<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Translation\Translator;

/**
 * The panel's API docs in the panel's language. The OpenAPI document and
 * the MCP catalog are written in English, once, where the API and the MCP
 * server read them; this puts their prose (each "title", "summary",
 * "description" and "instructions") into another language for reading in
 * the panel, from resources/lang/{locale}/api_docs.php, which maps each
 * English text to its translation.
 *
 * Keyed by the English text itself, a translation goes stale on its own
 * when the English changes: the text is then shown in English, and the
 * test that every text has a translation fails until it is written.
 * The document a key or an agent reads, and the download, stay English.
 */
final readonly class DocsTranslator
{
    /** The languages the panel speaks; English is the docs' own. */
    public const LOCALES = ['en', 'ja', 'zh_CN', 'zh_TW'];

    /** The keys whose text is prose to translate. */
    private const PROSE = ['title', 'summary', 'description', 'instructions'];

    public function __construct(private Translator $translator) {}

    /**
     * The panel's language when it is one the panel speaks, or null for
     * English and anything else: only a known name reaches the translator,
     * which reads a file by it.
     */
    public static function locale(mixed $given): ?string
    {
        return is_string($given) && $given !== 'en' && in_array($given, self::LOCALES, true) ? $given : null;
    }

    /**
     * The docs with their prose in the language, or as they are for null.
     * Text with no translation stays English.
     *
     * @template T of array<array-key, mixed>
     *
     * @param  T  $docs
     * @return T
     */
    public function translate(array $docs, ?string $locale): array
    {
        if ($locale === null) {
            return $docs;
        }

        $dictionary = $this->dictionary($locale);

        /** @var T */
        return self::map($docs, static fn (string $text): string => $dictionary[$text] ?? $text);
    }

    /**
     * English text => its translation, for the language.
     *
     * @return array<string, string>
     */
    public function dictionary(string $locale): array
    {
        $lines = $this->translator->get('shieldon::api_docs', [], $locale);

        return is_array($lines) ? array_filter($lines, is_string(...)) : [];
    }

    /**
     * Every text of the docs to translate, once each, in order.
     *
     * @param  array<array-key, mixed>  $docs
     * @return list<string>
     */
    public static function texts(array $docs): array
    {
        $texts = [];
        self::map($docs, static function (string $text) use (&$texts): string {
            $texts[$text] = true;

            return $text;
        });

        return array_map(strval(...), array_keys($texts));
    }

    /**
     * The docs with each prose text passed through $translate. Objects,
     * such as an empty schema's "properties", and examples are left as
     * they are.
     *
     * @param  array<array-key, mixed>  $docs
     * @param  callable(string): string  $translate
     * @return array<array-key, mixed>
     */
    private static function map(array $docs, callable $translate, ?string $parent = null): array
    {
        foreach ($docs as $key => $value) {
            // An example is data, as the API answers it: never translated.
            // That is "example", a schema's list of "examples", and the
            // "value" of a named example (its "summary" is prose). A
            // property named "example" is a schema like any other.
            $example = match ($parent) {
                'properties' => false,
                'examples' => false,
                'named-example' => $key === 'value',
                default => $key === 'example' || ($key === 'examples' && is_array($value) && array_is_list($value)),
            };

            if ($example) {
                continue;
            }

            if (is_array($value)) {
                $docs[$key] = self::map($value, $translate, match (true) {
                    $parent === 'properties' => null,
                    $parent === 'examples' => 'named-example',
                    $key === 'properties', $key === 'examples' => (string) $key,
                    default => null,
                });
            } elseif (is_string($value) && $value !== '' && in_array($key, self::PROSE, true)) {
                $docs[$key] = $translate($value);
            }
        }

        return $docs;
    }
}
