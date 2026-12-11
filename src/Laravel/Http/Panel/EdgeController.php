<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\JsonResponse;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * GET shieldon.panel.api.edge: how the edge firewalls are set up and
 * what the last sync of each did. Only the names of the providers and
 * their safe messages are shown, never a credential.
 */
final readonly class EdgeController
{
    public function __construct(
        private EdgeSetup $setup,
        private EdgeStateRepository $state,
        private Config $config,
    ) {}

    public function __invoke(): JsonResponse
    {
        $problems = [];

        try {
            [, $problems] = $this->setup->providers();
        } catch (Throwable $e) {
            $problems = ['edge' => EdgeSetup::describe($e)];
        }

        try {
            $syncs = $this->state->syncs();
        } catch (Throwable) {
            // The table is missing (migrate) or the database is down: the
            // panel still shows the setup.
            $syncs = null;
        }

        $options = Options::from($this->config, 'edge');

        return new JsonResponse([
            'drivers' => $this->setup->drivers(),
            'dry_run' => $this->setup->dryRun(),
            'max_entries' => $options->int('max_entries', 1000),
            'problems' => (object) $problems,
            'syncs' => $syncs === null ? null : array_map(static fn (EdgeSyncRecord $record): array => Json::edgeSync($record), $syncs),
        ]);
    }
}
