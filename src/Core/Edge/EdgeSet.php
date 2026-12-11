<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

/**
 * What an edge firewall holds, as a driver read it: the entries, each
 * one's id at the provider when removing it needs one, the versions the
 * provider gave the lists the set is kept in, for a driver whose updates
 * must name them, and the ids of duplicate items.
 *
 * $versions is keyed by the driver's own name for each list: AWS WAF
 * keeps IPv4 and IPv6 in two IP sets, each with its own lock token, keyed
 * by IpFamily value ("ipv4", "ipv6"); a provider with one list and one
 * ETag (Azure) uses one key.
 *
 * $duplicates are the provider's ids of items that come out as an entry
 * the set already holds ("192.0.2.1" next to "::ffff:192.0.2.1", or
 * "2001:db8::1/64" next to "2001:db8::/64"), as a hand edit can leave
 * them. EdgeSync removes them, so the list converges on one item per
 * entry.
 *
 * A driver hands it to EdgeBlocklist::apply() back, and gets the set
 * after the change, so batches can follow one another without reading
 * the set again.
 */
final readonly class EdgeSet
{
    /** @var array<string, EdgeEntry> Keyed by EdgeEntry::$cidr. */
    private array $entries;

    /** @var array<string, string> Keyed by EdgeEntry::$cidr. */
    private array $refs;

    /** @var list<string> */
    private array $duplicates;

    /**
     * @param  iterable<EdgeEntry>  $entries
     * @param  array<string, string>  $refs  The provider's id of an entry, keyed by its EdgeEntry::$cidr.
     * @param  array<string, string>  $versions  The provider's version of each list (lock token, ETag), keyed by the driver's name for the list.
     * @param  list<string>  $duplicates  The provider's ids of items that repeat an entry of the set.
     */
    public function __construct(iterable $entries = [], array $refs = [], public array $versions = [], array $duplicates = [])
    {
        $keyed = [];

        foreach ($entries as $entry) {
            $keyed[$entry->cidr] = $entry;
        }

        $this->entries = $keyed;
        $this->refs = array_intersect_key($refs, $keyed);
        $this->duplicates = array_values(array_unique($duplicates));
    }

    /**
     * @return list<EdgeEntry>
     */
    public function entries(): array
    {
        return array_values($this->entries);
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function has(EdgeEntry $entry): bool
    {
        return isset($this->entries[$entry->cidr]);
    }

    /**
     * The provider's id of $entry, or null when it has none here.
     */
    public function ref(EdgeEntry $entry): ?string
    {
        return $this->refs[$entry->cidr] ?? null;
    }

    /**
     * The provider's version of the list named $key, or null.
     */
    public function version(string $key): ?string
    {
        return $this->versions[$key] ?? null;
    }

    /**
     * The provider's ids of items that repeat an entry of this set.
     *
     * @return list<string>
     */
    public function duplicates(): array
    {
        return $this->duplicates;
    }

    /**
     * This set with only $ids as its duplicates, so that EdgeSync can hand
     * them to EdgeBlocklist::apply() in batches.
     *
     * @param  list<string>  $ids
     */
    public function withDuplicates(array $ids): self
    {
        return new self($this->entries, $this->refs, $this->versions, $ids);
    }

    /**
     * This set after adding $add, removing $remove and its duplicates.
     * Added entries have no id until the set is read again.
     *
     * @param  list<EdgeEntry>  $add
     * @param  list<EdgeEntry>  $remove
     * @param  array<string, string>  $versions  The provider's new versions of the lists changed; the others are kept.
     */
    public function with(array $add, array $remove, array $versions = []): self
    {
        $entries = $this->entries;

        foreach ($remove as $entry) {
            unset($entries[$entry->cidr]);
        }

        foreach ($add as $entry) {
            $entries[$entry->cidr] = $entry;
        }

        return new self($entries, $this->refs, $versions + $this->versions);
    }
}
