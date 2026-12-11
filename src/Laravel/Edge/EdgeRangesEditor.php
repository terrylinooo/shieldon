<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Edge;

use Illuminate\Http\Client\Factory as Http;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Core\Http\ProxyRanges;
use Shieldon\Core\Net\IpRange;
use Shieldon\Laravel\Storage\EdgeRangesStore;

/**
 * Changes the copy of an edge network's ranges every server reads
 * (EdgeRangesStore): refreshed from the provider's published list (as
 * shieldon:edge-ranges does), ranges added or removed by an
 * administrator, or deleted so the ranges Shieldon ships apply again.
 *
 * An edit is made to the ranges in force and stored as a whole, marked
 * with the day it was made; the next refresh replaces it with the
 * provider's list. Two edits at the same moment are not merged: the later
 * one wins, as with any other panel change.
 *
 * Every range is checked as the trusted-proxy logic needs it: a range
 * added by hand by EdgeRanges::manual() (no range wider than a provider
 * has, no private or special-purpose range), every list by EdgeRanges
 * (at least one range, at most MAX_RANGES).
 */
final readonly class EdgeRangesEditor
{
    public function __construct(
        private EdgeRangesStore $store,
        private Http $http,
        private Clock $clock,
    ) {}

    /**
     * Whether the panel can refresh $edge: it publishes its list at a
     * fixed address. Azure's moves every week (shieldon:edge-ranges
     * --file), and Google publishes none.
     */
    public static function refreshable(TrustedEdge $edge): bool
    {
        return isset(EdgeRanges::SOURCES[$edge->value]);
    }

    /**
     * The ranges $edge publishes, read from $file or fetched from where it
     * publishes them, and the address they come from.
     *
     * @return array{list<string>, string}
     *
     * @throws InvalidArgumentException when the list is not what $edge publishes, or $edge publishes none at a fixed address and no $file is given.
     * @throws RuntimeException when the list cannot be fetched or read.
     */
    public function published(TrustedEdge $edge, ?string $file = null): array
    {
        $source = EdgeRanges::SOURCES[$edge->value] ?? null;

        if ($file === null && $source === null) {
            throw new InvalidArgumentException($edge === TrustedEdge::Google
                ? 'Google publishes no list of its load balancers\' ranges: Shieldon ships the ones its documentation names.'
                : sprintf('Download the "Azure IP Ranges and Service Tags" file from %s and pass it to php artisan shieldon:edge-ranges azure --file.', EdgeRanges::AZURE_DOWNLOAD));
        }

        $source ??= EdgeRanges::AZURE_DOWNLOAD;
        $body = $file === null ? $this->fetch($source) : $this->read($file);

        return [EdgeRanges::parse($edge, $body), $source];
    }

    /**
     * Store the list $edge publishes in place of the copy, edits included.
     *
     * @throws InvalidArgumentException|RuntimeException as published() and EdgeRangesStore::put() do.
     */
    public function refresh(TrustedEdge $edge, ?string $file = null): ProxyRanges
    {
        [$ranges, $source] = $this->published($edge, $file);

        return $this->store->put($edge, $ranges, $this->today(), $source);
    }

    /**
     * Add $ranges to those in force.
     *
     * @param  list<string>  $ranges
     * @return array{ProxyRanges, int} The ranges now in force, and how many were new.
     *
     * @throws InvalidArgumentException when a range is not one an edge could connect from (EdgeRanges::manual()), or the list grows past EdgeRanges::MAX_RANGES.
     * @throws RuntimeException when the copy cannot be stored.
     */
    public function add(TrustedEdge $edge, array $ranges): array
    {
        $current = $this->store->ranges($edge);
        $new = array_diff(array_map(static fn (string $range): string => EdgeRanges::manual($edge, $range), $ranges), $current->ranges);

        if ($new === []) {
            return [$current, 0];
        }

        return [$this->store->put($edge, [...$current->ranges, ...$new], $current->updated, $current->source, $this->today()), count(array_unique($new))];
    }

    /**
     * Take $ranges out of those in force. At least one must stay: to go
     * back to the shipped ranges, reset().
     *
     * @param  list<string>  $ranges
     * @return array{ProxyRanges, int} The ranges now in force, and how many were taken out.
     *
     * @throws InvalidArgumentException when a range is not valid, none of them is in the list, or none would be left.
     * @throws RuntimeException when the copy cannot be stored.
     */
    public function remove(TrustedEdge $edge, array $ranges): array
    {
        $current = $this->store->ranges($edge);
        $gone = array_map(static fn (string $range): string => IpRange::parse($range)->cidr(), $ranges);
        $left = array_values(array_diff($current->ranges, $gone));
        $removed = count($current->ranges) - count($left);

        if ($removed === 0) {
            throw new InvalidArgumentException(sprintf('None of these ranges is in the %s list.', $edge->label()));
        }

        if ($left === []) {
            throw new InvalidArgumentException(sprintf('At least one %s range must stay; reset to the ranges Shieldon ships instead.', $edge->label()));
        }

        return [$this->store->put($edge, $left, $current->updated, $current->source, $this->today()), $removed];
    }

    /**
     * Delete the copy, so the ranges Shieldon ships apply again.
     *
     * @throws RuntimeException when the copy cannot be deleted.
     */
    public function reset(TrustedEdge $edge): ProxyRanges
    {
        return $this->store->forget($edge);
    }

    private function today(): string
    {
        return $this->clock->now()->format('Y-m-d');
    }

    private function fetch(string $url): string
    {
        $response = $this->http->withoutRedirecting()->timeout(30)->acceptJson()->get($url);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('%s answered with HTTP %d.', $url, $response->status()));
        }

        return $response->body();
    }

    private function read(string $file): string
    {
        $body = is_file($file) && is_readable($file) ? file_get_contents($file) : false;

        if ($body === false) {
            throw new RuntimeException(sprintf('%s cannot be read.', $file));
        }

        return $body;
    }
}
