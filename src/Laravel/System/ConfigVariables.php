<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

/**
 * Which environment variable sets which key of config/shieldon.php, read
 * from the file itself (every "'key' => env('NAME', ...)"), so the System
 * page lists what the file reads and never a copy kept by hand. The
 * app's published file is read when there is one, the package's
 * otherwise. Only the file's text is read: it is never included, and no
 * environment variable is read here.
 */
final readonly class ConfigVariables
{
    /** The package's own copy, read when the app has not published one. */
    public const PACKAGE_FILE = __DIR__.'/../../../config/shieldon.php';

    /**
     * @param  list<string>  $files  The files to try, in order; the first that can be read is used.
     */
    public function __construct(private array $files) {}

    /**
     * The file read, or null when none can be.
     */
    public function file(): ?string
    {
        foreach ($this->files as $file) {
            if (is_file($file) && is_readable($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Each key (as under "shieldon.", in dot notation) and the variable
     * that sets it, in the order of the file.
     *
     * @return array<string, string>
     */
    public function map(): array
    {
        $file = $this->file();
        $source = $file === null ? false : file_get_contents($file);

        return $source === false ? [] : self::parse($source);
    }

    /**
     * Walks the tokens of a configuration file that returns an array:
     * the keys of the arrays it opens, and each env() call that is the
     * value of a key. A value inside a list (no key) is left out.
     *
     * @return array<string, string>
     */
    public static function parse(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn (mixed $token): bool => ! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], true),
        ));

        /** @var list<string|null> $path */
        $path = [];
        $key = null;
        $found = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $next = $tokens[$i + 1] ?? null;

            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && is_array($next) && $next[0] === T_DOUBLE_ARROW) {
                $key = self::unquote($token[1]);
                $i++;

                continue;
            }

            if ($token === '[') {
                $path[] = $key;
                $key = null;

                continue;
            }

            if ($token === ']') {
                array_pop($path);
                $key = null;

                continue;
            }

            if ($token === ',') {
                $key = null;

                continue;
            }

            $name = $tokens[$i + 2] ?? null;

            if ($key !== null && is_array($token) && $token[0] === T_STRING && strtolower($token[1]) === 'env'
                && $next === '(' && is_array($name) && $name[0] === T_CONSTANT_ENCAPSED_STRING) {
                // The outer [ of "return [" has no key; every other level must.
                $keys = array_slice($path, 1);

                if (! in_array(null, $keys, true)) {
                    $found[implode('.', [...$keys, $key])] = self::unquote($name[1]);
                }

                $key = null;
            }
        }

        return $found;
    }

    private static function unquote(string $literal): string
    {
        return stripslashes(substr($literal, 1, -1));
    }
}
