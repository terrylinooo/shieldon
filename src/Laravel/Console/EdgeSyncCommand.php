<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Shieldon\Laravel\Edge\EdgeRunner;
use Shieldon\Laravel\Edge\EdgeSetup;
use Throwable;

/**
 * Push the permanent bans to the edge firewalls in shieldon.edge.drivers.
 * Schedule it in routes/console.php, so failures, unbans, expired bans and
 * edits made at the provider converge, once for all your servers:
 *
 *     Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
 *
 * Exits with 1 when a provider failed, so the scheduler can say so.
 */
final class EdgeSyncCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:edge-sync
        {--dry-run : Only show what would be added and removed}';

    /** @var string */
    protected $description = 'Push the permanent bans to the edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF)';

    /** @var string */
    protected $help = <<<'HELP'
        Schedule it in routes/console.php. With several servers, run it on one of them only
        (onOneServer() needs a default cache store every server shares, such as redis,
        memcached or database; see docs/3.x/several-servers.md):

            Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
        HELP;

    public function handle(EdgeSetup $setup, EdgeRunner $runner): int
    {
        try {
            if (! $setup->enabled()) {
                $this->components->info('No edge firewall is configured (shieldon.edge.drivers, SHIELDON_EDGE_DRIVERS, or the panel\'s Edge firewalls page): nothing to sync.');

                return self::SUCCESS;
            }

            $dryRun = (bool) $this->option('dry-run') || $setup->dryRun();
            $results = $runner->run($dryRun);
        } catch (Throwable $e) {
            $this->components->error('The edge sync could not start: '.EdgeSetup::describe($e));

            return self::FAILURE;
        }

        if ($results === null) {
            $this->components->warn('Another edge sync is running; this one is skipped.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->components->info($setup->dryRun() ? 'Dry run (shieldon.edge.dry_run): nothing is changed.' : 'Dry run: nothing is changed.');
        }

        $failed = false;

        foreach ($results as $result) {
            $this->components->twoColumnDetail(
                $result->summary(),
                $result->succeeded() ? '<fg=green;options=bold>OK</>' : '<fg=red;options=bold>FAIL</>',
            );

            if ($dryRun && $this->output->isVerbose()) {
                foreach ($result->toAdd as $entry) {
                    $this->line('  + '.$entry->cidr);
                }

                foreach ($result->toRemove as $entry) {
                    $this->line('  - '.$entry->cidr);
                }
            }

            $failed = $failed || ! $result->succeeded();
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
