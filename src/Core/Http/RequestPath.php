<?php

declare(strict_types=1);

namespace Shieldon\Core\Http;

/**
 * Two readings of a request path, which the components built in the
 * panel compare (Component::matches()):
 *
 * - routed(): what Laravel's router matches (its UriValidator): the raw
 *   path with its trailing "/" trimmed, then decoded once. "/%61dmin"
 *   and "/admin/" are "/admin", but a leading "//", "." and ".."
 *   segments stay, and so does a "/" that was encoded ("/admin%2F" is
 *   "/admin/", "/%2Fadmin" is "//admin"): the router routes none of
 *   them to "admin", and a catch-all route still answers them. Other
 *   routers may read a path differently; an allow needs both readings
 *   to match (Component::matches()), so that stays on the safe side.
 * - normalize(): the path as it would be once resolved, which a web
 *   server, a proxy or the app itself may do: also without "//", "."
 *   or "..", so "/x/../admin" is "/admin".
 *
 * Both take the raw path (still percent-encoded, as in REQUEST_URI),
 * percent-decode it once (as the router does, so "%2561" stays "%61")
 * and drop anything from "?" or "#" on, and both start with "/". For a
 * path without "//", ".", ".." or an encoded "/", they are the same.
 */
final class RequestPath
{
    public static function routed(string $path): string
    {
        $path = rtrim(substr($path, 0, strcspn($path, '?#')), '/');

        return rawurldecode($path === '' ? '/' : $path);
    }

    public static function normalize(string $path): string
    {
        $segments = [];

        foreach (explode('/', rawurldecode(substr($path, 0, strcspn($path, '?#')))) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return '/'.implode('/', $segments);
    }
}
