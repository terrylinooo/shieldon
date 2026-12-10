<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

/**
 * The page a challenged visitor goes back to: a path on this host, or "/".
 *
 * Both ends use it: the challenge page, which puts the requested URI in
 * its form and its "get a new check" link, and the challenge route, which
 * redirects to what the form sent back. Anything that could leave the
 * site (a scheme, "//host", a backslash, control characters) becomes "/",
 * so neither the page nor the route can serve as an open redirect, even
 * for a request such as GET //evil.example/x.
 */
final class ReturnPath
{
    public const MAX_LENGTH = 2048;

    public static function from(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > self::MAX_LENGTH || preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20\x7f]*\z#', $value) !== 1) {
            return '/';
        }

        return $value;
    }
}
