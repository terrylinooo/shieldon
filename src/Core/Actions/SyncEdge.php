<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Events\EdgeSynced;

/**
 * Push the permanent bans to the edge firewalls (EdgeSync) and keep what
 * each run did in an EdgeStateRepository, for the admin panel and health
 * checks. A dry run changes nothing and records nothing.
 *
 * It never throws for a provider: a provider that failed, or whose
 * settings could not be built ($unbuilt), has a result with its error.
 * Only a failure of the state store itself is thrown, after every
 * provider has run.
 */
final readonly class SyncEdge
{
    /**
     * @param  array<string, string>  $unbuilt  Providers whose settings could not be built: a safe message (EdgeLog::describe()), keyed by name.
     * @param  array<string, string>  $services  The service of an unbuilt provider ("Cloudflare"), keyed by name; the name stands in for it otherwise.
     */
    public function __construct(
        private EdgeSync $sync,
        private EdgeStateRepository $state,
        private Clock $clock,
        private ?EventDispatcherInterface $events = null,
        private array $unbuilt = [],
        private array $services = [],
    ) {}

    /**
     * @return array<string, EdgeSyncResult> Keyed by the provider's name, the unbuilt ones first.
     */
    public function __invoke(bool $dryRun = false): array
    {
        $results = [];

        foreach ($this->unbuilt as $name => $error) {
            $results[$name] = new EdgeSyncResult($name, $this->services[$name] ?? $name, $dryRun, error: $error);
        }

        $results += $this->sync->run($dryRun);

        if (! $dryRun) {
            $now = $this->clock->now();

            foreach ($results as $result) {
                $this->state->record($result, $now);
            }

            $this->state->keepOnly(array_map('strval', array_keys($results)));
        }

        $this->events?->dispatch(new EdgeSynced($results, $dryRun));

        return $results;
    }
}
