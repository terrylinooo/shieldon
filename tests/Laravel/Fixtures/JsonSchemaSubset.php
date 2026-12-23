<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use DateTimeImmutable;
use LogicException;

/**
 * Just enough JSON Schema to hold the OpenAPI document to its examples,
 * and the API to them: the keywords the document uses (KEYWORDS). It is
 * a strict subset, stricter than JSON Schema where the API is:
 *
 * - an object may hold only the properties its schema names, unless
 *   additionalProperties allows more (a schema, or true) or it names none;
 * - "integer" is a PHP int: 3.0 is a number, not an integer;
 * - "date-time" is DATE_ATOM, as the API writes times
 *   (2026-12-01T08:30:00+00:00), a real date;
 * - a schema with $ref is the schema it points to: keywords beside $ref
 *   are ignored. A $ref that leads back to itself is refused (LogicException);
 * - "anyOf" holds when one of its schemas does (a reference or null, say);
 * - "pattern" is a PCRE pattern, unanchored as in JSON Schema.
 *
 * Values are decoded JSON, objects as PHP arrays: an empty array is taken
 * for an empty object as well as an empty list.
 */
final readonly class JsonSchemaSubset
{
    /** What it checks; the rest only describe. */
    public const KEYWORDS = [
        '$ref', 'anyOf', 'type', 'enum', 'format', 'properties', 'required', 'additionalProperties', 'items',
        'minimum', 'maximum', 'minItems', 'maxItems', 'maxLength', 'pattern',
        'description', 'default', 'examples',
    ];

    /**
     * @param  array<string, mixed>  $document  The OpenAPI document, for $ref.
     */
    public function __construct(private array $document) {}

    /**
     * Where $value breaks $schema, one message each; none when it fits.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function errors(mixed $value, array $schema, string $at = '$'): array
    {
        $schema = $this->resolve($schema);
        $errors = [];

        if (isset($schema['anyOf']) && $this->fitting($value, $schema['anyOf']) === null) {
            return [sprintf('%s: %s fits none of anyOf', $at, json_encode($value))];
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];

            if (! in_array(self::typeOf($value), $types, true) && ! ($value === [] && array_intersect(['array', 'object'], $types) !== [])
                && ! (is_int($value) && in_array('number', $types, true))) {
                return [sprintf('%s: %s is not %s', $at, self::typeOf($value), implode('|', $types))];
            }
        }

        if (isset($schema['enum']) && ! in_array($value, (array) $schema['enum'], true)) {
            $errors[] = sprintf('%s: %s is not one of the enum', $at, json_encode($value));
        }

        if (($schema['format'] ?? null) === 'date-time' && is_string($value) && ! self::isDateTime($value)) {
            $errors[] = sprintf('%s: "%s" is not an ISO 8601 date-time', $at, $value);
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[] = sprintf('%s: %s is below %s', $at, $value, $schema['minimum']);
            }

            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[] = sprintf('%s: %s is above %s', $at, $value, $schema['maximum']);
            }
        }

        if (is_string($value) && isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
            $errors[] = sprintf('%s: longer than %d', $at, $schema['maxLength']);
        }

        if (is_string($value) && isset($schema['pattern']) && preg_match("\x01".(string) $schema['pattern']."\x01u", $value) !== 1) {
            $errors[] = sprintf('%s: "%s" does not match %s', $at, $value, $schema['pattern']);
        }

        if (! is_array($value)) {
            return $errors;
        }

        if (array_is_list($value) && ($value !== [] || isset($schema['items']))) {
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                $errors[] = sprintf('%s: fewer than %d items', $at, $schema['minItems']);
            }

            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                $errors[] = sprintf('%s: more than %d items', $at, $schema['maxItems']);
            }

            foreach ($value as $i => $item) {
                $errors = [...$errors, ...$this->errors($item, $schema['items'] ?? [], sprintf('%s[%d]', $at, $i))];
            }

            return $errors;
        }

        foreach ($schema['required'] ?? [] as $name) {
            if (! array_key_exists($name, $value)) {
                $errors[] = sprintf('%s: "%s" is required', $at, $name);
            }
        }

        $properties = $schema['properties'] ?? null;
        $additional = $schema['additionalProperties'] ?? null;

        foreach ($value as $name => $item) {
            $where = sprintf('%s.%s', $at, $name);

            if (is_array($properties) && array_key_exists($name, $properties)) {
                $errors = [...$errors, ...$this->errors($item, $properties[$name], $where)];
            } elseif (is_array($additional)) {
                $errors = [...$errors, ...$this->errors($item, $additional, $where)];
            } elseif ($additional !== true && ($properties !== null || $additional === false)) {
                $errors[] = sprintf('%s: not in the schema', $where);
            }
        }

        return $errors;
    }

    /**
     * Where $actual's shape differs from $example's: the same keys in each
     * object the schema names the properties of, recursively, each item of
     * a list against the example's first. A map's keys, an open object's, null and the type
     * of a value that may be of several are data, not shape.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function shapeErrors(mixed $actual, mixed $example, array $schema, string $at = '$'): array
    {
        $schema = $this->resolve($schema);

        // Of several schemas, the one the answer fits.
        if (isset($schema['anyOf'])) {
            $fitting = $this->fitting($actual, $schema['anyOf']);

            return $fitting === null ? [] : $this->shapeErrors($actual, $example, $fitting, $at);
        }

        // Null, or a value that may be of several types (a setting's), is data.
        if ($actual === null || $example === null || count(array_diff((array) ($schema['type'] ?? []), ['null'])) > 1) {
            return [];
        }

        if (is_array($actual) !== is_array($example)) {
            return [sprintf('%s: %s in the answer, %s in the example', $at, self::typeOf($actual), self::typeOf($example))];
        }

        if (! is_array($actual) || ! is_array($example) || $actual === [] || $example === []) {
            return [];
        }

        // Every item of the answer against the example's first.
        if (array_is_list($actual) && array_is_list($example)) {
            $errors = [];

            foreach ($actual as $i => $item) {
                $errors = [...$errors, ...$this->shapeErrors($item, $example[0], $schema['items'] ?? [], sprintf('%s[%d]', $at, $i))];
            }

            return $errors;
        }

        $properties = $schema['properties'] ?? null;

        if (! is_array($properties)) {
            return [];
        }

        $errors = [];

        foreach (array_diff(array_keys($actual), array_keys($example)) as $name) {
            $errors[] = sprintf('%s.%s: in the answer, not in the example', $at, $name);
        }

        foreach (array_diff(array_keys($example), array_keys($actual)) as $name) {
            $errors[] = sprintf('%s.%s: in the example, not in the answer', $at, $name);
        }

        foreach (array_intersect(array_keys($actual), array_keys($example)) as $name) {
            $errors = [...$errors, ...$this->shapeErrors($actual[$name], $example[$name], $properties[$name] ?? [], sprintf('%s.%s', $at, $name))];
        }

        return $errors;
    }

    /**
     * Every keyword the schemas under $node use (their property names aside).
     *
     * @param  array<array-key, mixed>  $node
     * @return list<string>
     */
    public static function keywords(array $node): array
    {
        $found = [];

        foreach ($node as $key => $value) {
            if (is_string($key) && ! array_is_list($node)) {
                $found[] = $key;
            }

            if (! is_array($value) || in_array($key, ['enum', 'default', 'examples', 'required'], true)) {
                continue;
            }

            if ($key === 'properties') {
                foreach ($value as $property) {
                    $found = [...$found, ...(is_array($property) ? self::keywords($property) : [])];
                }

                continue;
            }

            $found = [...$found, ...self::keywords($value)];
        }

        return array_values(array_unique($found));
    }

    /**
     * The first of $schemas $value fits, or null for none.
     *
     * @param  list<array<string, mixed>>  $schemas
     * @return array<string, mixed>|null
     */
    private function fitting(mixed $value, array $schemas): ?array
    {
        foreach ($schemas as $schema) {
            if ($this->errors($value, $schema) === []) {
                return $schema;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function resolve(array $schema): array
    {
        $seen = [];

        while (isset($schema['$ref'])) {
            if (in_array($schema['$ref'], $seen, true)) {
                throw new LogicException(sprintf('%s leads back to itself.', $schema['$ref']));
            }

            $seen[] = $schema['$ref'];
            $node = $this->document;

            foreach (explode('/', substr((string) $schema['$ref'], 2)) as $part) {
                $node = $node[$part];
            }

            $schema = $node;
        }

        return $schema;
    }

    private static function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) && array_is_list($value) => 'array',
            default => 'object',
        };
    }

    private static function isDateTime(string $value): bool
    {
        // As the API writes times (DATE_ATOM), a real date included.
        $time = DateTimeImmutable::createFromFormat(DATE_ATOM, $value);

        return $time !== false && $time->format(DATE_ATOM) === $value;
    }
}
