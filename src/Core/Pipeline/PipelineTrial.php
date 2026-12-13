<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use Closure;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\TrialOutcome;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * A dry run of the pipeline for a sample request, for the Components
 * page's tester: which stage would decide, and why.
 *
 * Only the stages checked in memory run (StageCost::Memory: the IP,
 * user agent and header rules, the components built in the panel, and an
 * app's stage that says so), since they read the request alone and keep
 * nothing. Every other stage is skipped rather than run: it would count
 * the sample as a request, store a ban, or look up DNS. The result says
 * which were skipped before the decision, as a real request could have
 * been decided there.
 */
final readonly class PipelineTrial
{
    /**
     * @param  Closure(PipelineEntry): Stage  $build  Builds the stage of an entry that may run.
     */
    public function __construct(private Closure $build) {}

    /**
     * The step of every stage in order, the verdict, the stage that gave
     * it (null when every stage passed), and the stages skipped before it.
     *
     * @return array{steps: list<TrialStep>, verdict: Verdict, stage: string|null, skipped: list<string>}
     */
    public function run(PipelineLayout $layout, Visitor $visitor): array
    {
        $steps = [];
        $verdict = null;
        $decidedBy = null;
        $skipped = [];

        foreach ($layout->entries as $entry) {
            $id = $entry->id();

            if ($verdict !== null) {
                $steps[] = new TrialStep($id, $entry->enabled ? TrialOutcome::NotReached : TrialOutcome::Off);

                continue;
            }

            if (! $entry->enabled) {
                $steps[] = new TrialStep($id, TrialOutcome::Off);

                continue;
            }

            if ($entry->stage->cost !== StageCost::Memory) {
                $steps[] = new TrialStep($id, TrialOutcome::Skipped);
                $skipped[] = $id;

                continue;
            }

            $verdict = ($this->build)($entry)->inspect($visitor);

            if ($verdict === null) {
                $steps[] = new TrialStep($id, TrialOutcome::Passed);
            } else {
                $steps[] = new TrialStep($id, TrialOutcome::Decided, $verdict);
                $decidedBy = $id;
            }
        }

        return [
            'steps' => $steps,
            'verdict' => $verdict ?? Verdict::undecided(),
            'stage' => $decidedBy,
            'skipped' => $skipped,
        ];
    }
}
