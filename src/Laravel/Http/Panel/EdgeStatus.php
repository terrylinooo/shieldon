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
        $states = array_fill_keys(array_map(static fn (Rule $rule): string => $rule->ip, $rules), null);

        foreach ($this->classify($rules, $this->setup->drivers()) as $ip => $forDriver) {
            $reason = null;
            $providers = [];

            foreach ($forDriver as $name => ['held' => $held, 'reason' => $why]) {
                $reason ??= $why;
                $providers[$name] = match (true) {
                    $held => 'synced',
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
     * Where each permanent ban of $rules stands with the provider $name
     * alone: whether it held the entry after its last sync, why the ban
     * is kept off it (an EdgeExclusion value) and the entry as it is
     * pushed (null when the provider cannot hold it). Other rules are
     * left out, and all of them when $name is not configured.
     *
     * @param  list<Rule>  $rules
     * @return array<string, array{held: bool, reason: ?string, cidr: ?string}> Keyed by IP.
     */
    public function forProvider(string $name, array $rules): array
    {
        $states = [];

        foreach ($this->classify($rules, in_array($name, $this->setup->drivers(), true) ? [$name] : []) as $ip => $forDriver) {
            $states[$ip] = $forDriver[$name];
        }

        return $states;
    }

    /**
     * @param  list<Rule>  $rules
     * @param  list<string>  $drivers
     * @return array<string, array<string, array{held: bool, reason: ?string, cidr: ?string}>> By IP, then by driver.
     */
    private function classify(array $rules, array $drivers): array
    {
        $entries = [];

        foreach ($rules as $rule) {
            if ($drivers !== [] && $rule->type === RuleType::Deny) {
                $entries[$rule->ip] = EdgeEntry::fromRule($rule);
            }
        }

        if ($entries === []) {
            return [];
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
        $states = [];

        foreach ($own as $ip => $forDriver) {
            foreach ($forDriver as $name => $entry) {
                $states[$ip][$name] = [
                    'held' => $entry !== null && in_array($name, $holders[$entry->cidr] ?? [], true),
                    'reason' => $entry === null ? EdgeExclusion::Unsupported->value : $safety?->exclusion($entry)?->value,
                    'cidr' => $entry?->cidr,
                ];
            }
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
