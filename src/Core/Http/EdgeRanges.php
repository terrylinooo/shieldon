<?php

declare(strict_types=1);

namespace Shieldon\Core\Http;

use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Net\IpRange;
use Throwable;

/**
 * The published address ranges of the edge networks, which
 * VisitorFactory::forEdge() trusts as proxies.
 *
 * Shieldon ships them as data (EdgeRanges/<edge>.php) and never fetches
 * them on a request. They change from time to time, so a site refreshes
 * them into a directory of its own (load() prefers a file there), or into
 * a store every server shares (toArray() and fromArray(), as the Laravel
 * layer keeps them in its database), from:
 *
 * - Cloudflare: https://api.cloudflare.com/client/v4/ips
 *   (https://developers.cloudflare.com/api/resources/ips/methods/list/);
 * - AWS: the CLOUDFRONT_ORIGIN_FACING ranges of
 *   https://ip-ranges.amazonaws.com/ip-ranges.json, the servers CloudFront
 *   reaches origins from
 *   (https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html);
 * - Azure: the AzureFrontDoor.Backend service tag of the weekly
 *   "Azure IP Ranges and Service Tags" file, whose URL changes every
 *   week, so it is downloaded by hand
 *   (https://www.microsoft.com/download/details.aspx?id=56519,
 *   https://learn.microsoft.com/en-us/azure/frontdoor/origin-security);
 * - Google publishes no feed: its load balancers connect from the ranges
 *   its documentation names (130.211.0.0/22, 35.191.0.0/16 and
 *   2600:2d00:1:1::/64,
 *   https://docs.cloud.google.com/load-balancing/docs/https), shipped as
 *   they are.
 */
final class EdgeRanges
{
    /**
     * Where the published ranges are fetched from, for the edges that
     * publish them at a fixed address.
     */
    public const SOURCES = [
        'cloudflare' => 'https://api.cloudflare.com/client/v4/ips',
        'aws' => 'https://ip-ranges.amazonaws.com/ip-ranges.json',
    ];

    /**
     * The page the Azure file is downloaded from.
     */
    public const AZURE_DOWNLOAD = 'https://www.microsoft.com/download/details.aspx?id=56519';

    /**
     * The most ranges one edge may have: far above any provider's list,
     * so a wrong file is refused rather than trusted.
     */
    public const MAX_RANGES = 10_000;

    /**
     * The ranges for $edge: those refreshed into $directory when it has a
     * readable file for it, the shipped ones otherwise (with the problem
     * when a file there could not be used).
     */
    public static function load(TrustedEdge $edge, ?string $directory = null): ProxyRanges
    {
        $problem = null;

        if ($directory !== null && $directory !== '') {
            $file = self::file($edge, $directory);

            if (is_file($file)) {
                try {
                    return self::read($edge, $file, refreshed: true);
                } catch (Throwable $e) {
                    $problem = sprintf('%s could not be used (%s); the ranges Shieldon ships are used instead', $file, $e->getMessage());
                }
            }
        }

        return self::shipped($edge, $problem);
    }

    /**
     * The ranges Shieldon ships for $edge, with $problem saying why a
     * refreshed copy was not used, when there is one.
     */
    public static function shipped(TrustedEdge $edge, ?string $problem = null): ProxyRanges
    {
        $shipped = self::read($edge, self::file($edge, __DIR__.'/EdgeRanges'), refreshed: false);

        return new ProxyRanges($edge, $shipped->ranges, $shipped->updated, $shipped->source, false, $problem);
    }

    /**
     * Refreshed ranges kept as toArray() gave them (in a database row or a
     * cache entry, say), checked again as they are read.
     *
     * @throws InvalidArgumentException when $data is not such a list, or holds an invalid range.
     */
    public static function fromArray(TrustedEdge $edge, mixed $data): ProxyRanges
    {
        if (! is_array($data) || ! is_string($data['updated'] ?? null) || ! is_string($data['source'] ?? null)) {
            throw new InvalidArgumentException('not a list of ranges written by Shieldon');
        }

        $edited = $data['edited'] ?? null;

        return new ProxyRanges($edge, self::canonical($edge, self::list($data['ranges'] ?? null)), $data['updated'], $data['source'], true, edited: is_string($edited) ? $edited : null);
    }

    /**
     * $ranges for fromArray(), canonical and sorted; $edited is when an
     * administrator last changed them by hand, if ever.
     *
     * @param  list<string>  $ranges
     * @return array{updated: string, source: string, ranges: list<string>, edited?: string}
     *
     * @throws InvalidArgumentException when there is no range, too many, or an invalid one.
     */
    public static function toArray(TrustedEdge $edge, array $ranges, string $updated, string $source, ?string $edited = null): array
    {
        $data = ['updated' => $updated, 'source' => $source, 'ranges' => self::canonical($edge, $ranges)];

        return $edited === null ? $data : [...$data, 'edited' => $edited];
    }

    /**
     * A range an administrator adds to $edge's list by hand, in canonical
     * form. Held to more than a provider's list is: besides the width
     * canonical() refuses, a private, loopback, documentation or other
     * special-purpose range (EdgeSafety::RESERVED) is refused, since no
     * edge network connects from one; a load balancer of your own belongs
     * in the trusted proxies of the configuration instead.
     *
     * @throws InvalidArgumentException when $range is not a valid, public range an edge could connect from.
     */
    public static function manual(TrustedEdge $edge, string $range): string
    {
        [$cidr] = self::canonical($edge, [$range]);
        $parsed = IpRange::parse($cidr);

        foreach (EdgeSafety::RESERVED as $reserved) {
            if ($parsed->overlaps(IpRange::parse($reserved))) {
                throw new InvalidArgumentException(sprintf('"%s" is a private or special-purpose range (%s), not an address %s connects from; list a load balancer of your own in shieldon.trusted_proxies.proxies instead.', trim($range), $reserved, $edge->label()));
            }
        }

        return $cidr;
    }

    /**
     * The ranges in a file the provider publishes: Cloudflare's API
     * answer (or its plain list, one range a line), AWS's ip-ranges.json,
     * Azure's service tags file.
     *
     * @return list<string> Canonical CIDR ranges, sorted.
     *
     * @throws InvalidArgumentException when the file is not what $edge publishes, holds no range or an invalid one, or Google is asked for.
     */
    public static function parse(TrustedEdge $edge, string $body): array
    {
        $json = json_decode($body, true);
        $json = is_array($json) ? $json : [];

        $ranges = match ($edge) {
            TrustedEdge::Cloudflare => $json === []
                ? preg_split('/\s+/', trim($body), -1, PREG_SPLIT_NO_EMPTY)
                : array_merge(self::list($json['result']['ipv4_cidrs'] ?? null), self::list($json['result']['ipv6_cidrs'] ?? null)),
            TrustedEdge::Aws => self::aws($json),
            TrustedEdge::Azure => self::azure($json),
            TrustedEdge::Google => throw new InvalidArgumentException('Google publishes no list of its load balancers\' ranges; the ones in its documentation are shipped.'),
        };

        return self::canonical($edge, $ranges === false ? [] : $ranges);
    }

    /**
     * Write $ranges as $edge's file in $directory, atomically (a
     * temporary file renamed over the old one), readable by the web
     * server only through PHP.
     *
     * @param  list<string>  $ranges
     *
     * @throws InvalidArgumentException when a range is invalid.
     * @throws RuntimeException when the file cannot be written.
     */
    public static function write(TrustedEdge $edge, array $ranges, string $updated, string $source, string $directory): string
    {
        $contents = self::export($edge, self::canonical($edge, $ranges), $updated, $source);
        $file = self::file($edge, $directory);

        if (! is_dir($directory) && (file_exists($directory) || ! @mkdir($directory, 0755, true))) {
            throw new RuntimeException(sprintf('The directory %s could not be created.', $directory));
        }

        $temporary = is_dir($file) ? false : @tempnam($directory, '.edge-ranges-');

        if ($temporary === false || @file_put_contents($temporary, $contents) !== strlen($contents) || ! @chmod($temporary, 0640) || ! @rename($temporary, $file)) {
            // Leave no temporary file behind (none was made when tempnam() failed).
            is_string($temporary) && @unlink($temporary);

            throw new RuntimeException(sprintf('%s could not be written.', $file));
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }

        return $file;
    }

    /**
     * The PHP file that holds $ranges, as the shipped files are written.
     *
     * @param  list<string>  $ranges  Canonical and sorted (parse()).
     */
    public static function export(TrustedEdge $edge, array $ranges, string $updated, string $source): string
    {
        $lines = array_map(static fn (string $range): string => sprintf("        '%s',\n", $range), $ranges);

        return "<?php\n\ndeclare(strict_types=1);\n\n"
            .sprintf("// %s: written by Shieldon\\Core\\Http\\EdgeRanges::export(); refresh it with\n// php artisan shieldon:edge-ranges (docs/3.x/edge-firewalls.md).\n\n", $edge->value)
            ."return [\n"
            .sprintf("    'updated' => %s,\n", var_export($updated, true))
            .sprintf("    'source' => %s,\n", var_export($source, true))
            ."    'ranges' => [\n".implode('', $lines)."    ],\n];\n";
    }

    public static function file(TrustedEdge $edge, string $directory): string
    {
        return rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$edge->value.'.php';
    }

    /**
     * @throws InvalidArgumentException when the file does not hold a valid list.
     */
    private static function read(TrustedEdge $edge, string $file, bool $refreshed): ProxyRanges
    {
        $ranges = self::fromArray($edge, is_readable($file) ? require $file : null);

        return $refreshed ? $ranges : new ProxyRanges($edge, $ranges->ranges, $ranges->updated, $ranges->source);
    }

    /**
     * @param  array<array-key, mixed>  $json
     * @return list<string>
     */
    private static function aws(array $json): array
    {
        $ranges = [];

        foreach (['prefixes' => 'ip_prefix', 'ipv6_prefixes' => 'ipv6_prefix'] as $list => $key) {
            foreach (is_array($json[$list] ?? null) ? $json[$list] : [] as $prefix) {
                if (is_array($prefix) && ($prefix['service'] ?? null) === 'CLOUDFRONT_ORIGIN_FACING' && is_string($prefix[$key] ?? null)) {
                    $ranges[] = $prefix[$key];
                }
            }
        }

        return $ranges;
    }

    /**
     * @param  array<array-key, mixed>  $json
     * @return list<string>
     */
    private static function azure(array $json): array
    {
        foreach (is_array($json['values'] ?? null) ? $json['values'] : [] as $tag) {
            if (is_array($tag) && ($tag['name'] ?? null) === 'AzureFrontDoor.Backend') {
                return self::list($tag['properties']['addressPrefixes'] ?? null);
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }

    /**
     * $ranges in canonical CIDR form, without repeats, sorted by address
     * version, address and prefix.
     *
     * @param  list<string>  $ranges
     * @return list<string>
     *
     * @throws InvalidArgumentException when there is none, too many, or an invalid or too wide one.
     */
    private static function canonical(TrustedEdge $edge, array $ranges): array
    {
        if ($ranges === []) {
            throw new InvalidArgumentException(sprintf('No %s range was found.', $edge->label()));
        }

        if (count($ranges) > self::MAX_RANGES) {
            throw new InvalidArgumentException(sprintf('More than %d %s ranges were given.', self::MAX_RANGES, $edge->label()));
        }

        $parsed = [];

        foreach ($ranges as $range) {
            $ip = IpRange::parse(trim($range));

            // A provider's range is never this wide; trusting one would
            // let a large part of the internet name its own address.
            if ($ip->prefix() < ($ip->isIpv4() ? 8 : 16)) {
                throw new InvalidArgumentException(sprintf('"%s" is wider than any %s range.', $range, $edge->label()));
            }

            $parsed[$ip->cidr()] = $ip;
        }

        uasort($parsed, static function (IpRange $a, IpRange $b): int {
            [$addressA] = explode('/', $a->cidr(), 2);
            [$addressB] = explode('/', $b->cidr(), 2);

            return [$a->isIpv4() ? 0 : 1, inet_pton($addressA), $a->prefix()] <=> [$b->isIpv4() ? 0 : 1, inet_pton($addressB), $b->prefix()];
        });

        return array_map('strval', array_keys($parsed));
    }
}
