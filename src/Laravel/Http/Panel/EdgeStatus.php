<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Edge\EdgeSetup;
use Throwable;

/**
 * Where each permanent ban stands with the edge firewalls, for the
 * panel's rules: held by a provider after its last sync ("synced"), kept
 * off the edge for a reason ("excluded", with the EdgeExclusion value:
 * a safety exclusion, or "unsupported" when the driver cannot hold it,
 * such as an IPv6 ban without an IPv6 set), or not there yet ("pending":
 * the next sync adds it, unless the cap keeps it out).
 *
 * It reads only what the sync recorded, the exclusions in force and
 * the drivers' normalize(), never a provider.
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

        // Each entry as each built driver stores it (null: it cannot hold
        // it), as the sync pushes it; a driver that could not be built
        // takes it as it is.
        [$built] = $this->setup->providers();
        $own = [];
        $cidrs = [];

        foreach ($entries as $ip => $entry) {
            foreach ($drivers as $name) {
                $edge = $built[$name] ?? null;
                $own[$ip][$name] = $edge === null ? $entry : $edge->normalize($entry);
                $cidrs[] = ($own[$ip][$name] ?? $entry)->cidr;
            }
        }

        $holders = $this->state->holders(array_values(array_unique($cidrs)));
        $safety = $this->safety();

        foreach ($own as $ip => $forDriver) {
            $reason = null;
            $providers = [];

            foreach ($forDriver as $name => $entry) {
                $why = $entry === null ? EdgeExclusion::Unsupported->value : $safety?->exclusion($entry)?->value;
                $reason ??= $why;
                $providers[$name] = match (true) {
                    $entry !== null && in_array($name, $holders[$entry->cidr] ?? [], true) => 'synced',
                    $why !== null => 'excluded',
                    default => 'pending',
                };
            }

            $synced = count(array_keys($providers, 'synced', true));

            $states[$ip] = [
                'state' => match (true) {
                    $synced === count($providers) => 'synced',
                    $synced > 0 => 'partial',
                    ! in_array('pending', $providers, true) => 'excluded',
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
