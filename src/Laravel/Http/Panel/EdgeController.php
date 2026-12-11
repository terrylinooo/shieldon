<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * shieldon.panel.api.edge.*: how the edge firewalls are set up, what the
 * last sync of each did, a connection test per provider and a sync on
 * demand. Only the names of the providers, counts and their safe
 * messages are shown, never a credential. Their settings are edited
 * through the settings API, like every other run-time setting.
 */
final readonly class EdgeController
{
    public function __construct(
        private EdgeSetup $setup,
        private EdgeStateRepository $state,
        private Config $config,
    ) {}

    /**
     * GET edge
     */
    public function show(): JsonResponse
    {
        $problems = [];
        $drivers = [];
        $dryRun = false;
        $cap = 1000;

        try {
            [, $problems] = $this->setup->providers();
            $settings = $this->setup->settings();
            $drivers = $this->setup->drivers($settings);
            $options = Options::of($settings, 'edge');
            $dryRun = $options->bool('dry_run', false);
            $cap = $options->int('max_entries', 1000);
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

        $proxies = $this->config->get('shieldon.trusted_proxies.preset');

        return new JsonResponse([
            'drivers' => $drivers,
            'dry_run' => $dryRun,
            'max_entries' => $cap,
            'problems' => (object) $problems,
            'syncs' => $syncs === null ? null : array_map(static fn (EdgeSyncRecord $record): array => Json::edgeSync($record), $syncs),
            // Read once per process from config/shieldon.php, never stored:
            // a wrong edge would give every visitor the edge's address.
            'trusted_proxy' => is_string($proxies) && trim($proxies) !== '' ? strtolower(trim($proxies)) : null,
        ]);
    }

    /**
     * POST edge/test/{provider}: build the provider from the settings in
     * force, listed in "drivers" or not, and read its list. Nothing is
     * changed. A failure is a result, not an error: 200 with "ok" false
     * and a safe message.
     */
    public function test(string $provider): JsonResponse
    {
        try {
            $edge = $this->setup->provider($provider);
            $held = $edge->read()->count();
        } catch (Throwable $e) {
            return new JsonResponse(['ok' => false, 'provider' => EdgeSetup::DRIVERS[$provider], 'message' => EdgeSetup::describe($e)]);
        }

        return new JsonResponse(['ok' => true, 'provider' => $edge->provider(), 'held' => $held]);
    }

    /**
     * POST edge/sync: queue a sync now, as a ban does (the dry run
     * applies), unless one is queued already. On the "sync" queue
     * connection it runs before this answers. 422 when no driver is on.
     * A sync asked for goes into the audit log.
     */
    public function sync(Request $request, QueueEdgeSync $queue, ExceptionHandler $exceptions, AuditTrail $audit): JsonResponse
    {
        try {
            if (! $this->setup->enabled()) {
                return new JsonResponse(['message' => 'No edge firewall is switched on.'], 422);
            }

            $queued = $queue->queue(0);
        } catch (Throwable $e) {
            $exceptions->report($e);

            return new JsonResponse(['message' => 'The sync could not be queued: '.EdgeSetup::describe($e)], 500);
        }

        $result = ['queued' => $queued, 'dry_run' => $this->setup->dryRun()];
        $audit->record($request, AuditEvent::EdgeSync, after: $result);

        return new JsonResponse($result);
    }
}
