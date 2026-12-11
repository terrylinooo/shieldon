<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Edge\EdgeSetup;
use Throwable;

/**
 * Where each permanent ban stands with the edge firewalls, for the
 * panel's rules: held by a provider after its last sync ("synced"), kept
 * off the edge for a reason ("excluded", with the EdgeExclusion value),
 * or not there yet ("pending": the next sync adds it, unless the cap
 * keeps it out).
 *
 * It reads only what the sync recorded and the exclusions in force,
 * never a provider.
 */
final readonly class EdgeStatus
{
    public function __construct(
        private EdgeSetup $setup,
        private EdgeStateRepository $state,
    ) {}

    /**
     * @param  list<Rule>  $rules
     * @return array<string, array{state: string, reason: ?string, providers: array<string, string>}|null> Keyed by IP; null for a rule that is not pushed, or when no edge is configured.
     */
    public function forRules(array $rules): array
    {
        $drivers = $this->setup->drivers();
        $states = [];
        $entries = [];

        foreach ($rules as $rule) {
            $states[$rule->ip] = null;

            if ($drivers !== [] && $rule->type === RuleType::Deny) {
                $entries[$rule->ip] = EdgeEntry::fromRule($rule);
            }
        }

        if ($entries === []) {
            return $states;
        }

        $holders = $this->state->holders(array_values(array_map(static fn (EdgeEntry $entry): string => $entry->cidr, $entries)));
        $safety = $this->safety();

        foreach ($entries as $ip => $entry) {
            $held = $holders[$entry->cidr] ?? [];
            $reason = $safety?->exclusion($entry)?->value;
            $providers = [];

            foreach ($drivers as $name) {
                $providers[$name] = match (true) {
                    in_array($name, $held, true) => 'synced',
                    $reason !== null => 'excluded',
                    default => 'pending',
                };
            }

            $synced = count(array_keys($providers, 'synced', true));

            $states[$ip] = [
                'state' => match (true) {
                    $reason !== null => 'excluded',
                    $synced === count($providers) => 'synced',
                    $synced > 0 => 'partial',
                    default => 'pending',
                },
                'reason' => $reason,
                'providers' => $providers,
            ];
        }

        return $states;
    }

    /**
     * The exclusions in force, or none when they cannot be built (a
     * malformed never_block shows in shieldon:doctor and the sync).
     */
    private function safety(): ?EdgeSafety
    {
        try {
            return $this->setup->safety();
        } catch (Throwable) {
            return null;
        }
    }
}
