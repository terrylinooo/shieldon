<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Shieldon\Core\Edge\EdgeEntry;

/**
 * An administrator keeps addresses off the edge firewalls while the
 * firewall still bans them: they are added to the "edge.never_block"
 * run-time setting (through UpdateSettings, so the change is stored,
 * checked and announced like any other), and the next sync removes them
 * from every provider.
 *
 * The list in force is kept, the configuration's included, so storing it
 * never drops an address config/shieldon.php gave.
 */
final readonly class KeepOffEdge
{
    public const SETTING = 'edge.never_block';

    public function __construct(private UpdateSettings $update) {}

    /**
     * Returns the list now in force. Addresses it covers already are not
     * added again; nothing is stored when none is new.
     *
     * @param  list<string>  $ranges  Addresses and CIDR ranges.
     * @return list<string>
     *
     * @throws InvalidArgumentException when an entry is not an address or range, or the settings refuse the list.
     */
    public function __invoke(array $ranges): array
    {
        $list = self::strings(($this->update)([])->get(self::SETTING));
        $known = [];

        // The settings in force hold valid ranges only.
        foreach ($list as $range) {
            $known[(new EdgeEntry($range))->cidr] = true;
        }

        $new = [];

        foreach ($ranges as $range) {
            $entry = new EdgeEntry($range);

            if (! isset($known[$entry->cidr])) {
                $known[$entry->cidr] = true;
                $new[] = $entry->notation();
            }
        }

        if ($new === []) {
            return $list;
        }

        return self::strings(($this->update)([self::SETTING => [...$list, ...$new]])->get(self::SETTING));
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
