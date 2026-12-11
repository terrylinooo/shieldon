<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

/**
 * What an edge firewall holds, as a driver read it: the entries, each
 * one's id at the provider when removing it needs one, and the version
 * the provider gave the whole set (AWS WAF's lock token, an Azure ETag),
 * for a driver whose updates must name it.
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

    /**
     * @param  iterable<EdgeEntry>  $entries
     * @param  array<string, string>  $refs  The provider's id of an entry, keyed by its EdgeEntry::$cidr.
     */
    public function __construct(iterable $entries = [], array $refs = [], public ?string $version = null)
    {
        $keyed = [];

        foreach ($entries as $entry) {
            $keyed[$entry->cidr] = $entry;
        }

        $this->entries = $keyed;
        $this->refs = array_intersect_key($refs, $keyed);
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
     * This set after adding $add and removing $remove. Added entries have
     * no id until the set is read again.
     *
     * @param  list<EdgeEntry>  $add
     * @param  list<EdgeEntry>  $remove
     * @param  string|null  $version  The provider's new version of the set; null keeps this one.
     */
    public function with(array $add, array $remove, ?string $version = null): self
    {
        $entries = $this->entries;

        foreach ($remove as $entry) {
            unset($entries[$entry->cidr]);
        }

        foreach ($add as $entry) {
            $entries[$entry->cidr] = $entry;
        }

        return new self($entries, $this->refs, $version ?? $this->version);
    }
}
