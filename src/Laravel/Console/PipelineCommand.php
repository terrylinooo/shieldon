<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Pipeline\OrderJudge;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Inspection\PipelineChanges;

/**
 * The inspection pipeline as it runs: each stage in order, on or off,
 * and whether that was set on the Rule components page over
 * shieldon.stages. --reset forgets what the page stored, so the
 * configuration alone decides again (as its "Back to the configuration"
 * button does), recorded in the audit log. It first says which stages
 * that switches off and what the order check then finds, and asks;
 * without a terminal to ask on, it needs --force.
 */
final class PipelineCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:pipeline
        {--reset : Forget the order and switches saved on the Rule components page}
        {--force : Reset without asking, as a script must}';

    /** @var string */
    protected $description = 'Show the inspection pipeline, or put it back to the configuration';

    public function handle(PipelineChanges $changes, UpdateSettings $update, AuditTrail $audit, OrderJudge $judge): int
    {
        if ($this->option('reset')) {
            if (! $this->option('force') && ! $this->confirmReset($changes, $judge)) {
                return $this->input->isInteractive() ? self::SUCCESS : self::FAILURE;
            }

            try {
                [$before, $after] = $changes->locked(static fn (): array => $changes->reset($update));
            } catch (LockTimeoutException) {
                $this->components->error('Another change to the pipeline is being saved. Try again.');

                return self::FAILURE;
            }

            if ($before->stored) {
                $audit->console('shieldon:pipeline', AuditEvent::PipelineReset, 'pipeline', PipelineChanges::audited($before), PipelineChanges::audited($after));
                $this->components->info('The pipeline follows shieldon.stages again, from the next request.');
            } else {
                $this->components->info('Nothing was saved over shieldon.stages.');
            }

            $this->show($after);

            return self::SUCCESS;
        }

        [, $layout, $broken] = $changes->current();
        $this->show($layout);

        foreach ($broken as $id => $message) {
            $this->components->warn(sprintf('component:%d is left out: %s', $id, $message));
        }

        return self::SUCCESS;
    }

    /**
     * Say what a reset changes, and ask. Nothing stored asks nothing.
     */
    private function confirmReset(PipelineChanges $changes, OrderJudge $judge): bool
    {
        [$settings, $before] = $changes->current();

        if (! $before->stored) {
            return true;
        }

        if (! $this->input->isInteractive()) {
            $this->components->error('Run it with --force to reset without a terminal to confirm on.');

            return false;
        }

        $after = $before->reset();
        $off = PipelineChanges::switchedOff($before, $after);

        if ($off !== []) {
            $this->components->warn('This switches off: '.implode(', ', $off).'.');
        }

        foreach ($judge->judge($after, PipelineChanges::temporaryBans($settings)) as $finding) {
            $this->components->warn(sprintf('Then the order check finds %s%s.', $finding->problem->value, $finding->stage === null ? '' : ' ('.$finding->stage.')'));
        }

        return $this->confirm('Put the pipeline back to shieldon.stages?');
    }

    private function show(PipelineLayout $layout): void
    {
        $overrides = $layout->overrides();
        $switched = array_flip([...$overrides['enabled'], ...$overrides['disabled']]);

        $this->table(['#', 'Stage', 'Runs', 'Set'], array_map(static fn (PipelineEntry $entry, int $index): array => [
            $index + 1,
            $entry->id(),
            $entry->enabled ? 'on' : 'off',
            isset($switched[$entry->id()]) ? 'on the Rule components page' : 'by shieldon.stages',
        ], $layout->entries, array_keys($layout->entries)));

        $this->line($layout->moved() ? 'The order was saved on the Rule components page.' : 'The order is the one shieldon.stages gives.');
    }
}
