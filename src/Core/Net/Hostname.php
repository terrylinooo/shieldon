<?php

declare(strict_types=1);

namespace Shieldon\Core\Net;

/**
 * Helpers for comparing DNS hostnames.
 */
final class Hostname
{
    /**
     * Lower-case a hostname and drop the trailing dot of a fully qualified name.
     */
    public static function normalize(string $hostname): string
    {
        return strtolower(rtrim(trim($hostname), '.'));
    }

    /**
     * Whether $hostname is $domain or one of its subdomains.
     *
     * "crawl-66-249-66-1.googlebot.com" is within "googlebot.com" (a leading
     * dot is allowed, ".googlebot.com"), but "evilgooglebot.com" is not.
     */
    public static function isWithin(string $hostname, string $domain): bool
    {
        $hostname = self::normalize($hostname);
        $domain = self::normalize(ltrim(trim($domain), '.'));

        if ($hostname === '' || $domain === '') {
            return false;
        }

        return $hostname === $domain || str_ends_with($hostname, '.'.$domain);
    }
}
