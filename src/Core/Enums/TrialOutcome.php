<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What happened to one stage in a dry run of the pipeline (PipelineTrial).
 */
enum TrialOutcome: string
{
    /** Switched off: it does not run. */
    case Off = 'off';

    /**
     * Not run: it counts, stores or looks something up (its cost is not
     * StageCost::Memory), or says nothing of its cost, so a dry run must
     * not run it. On a real request it might decide here.
     */
    case Skipped = 'skipped';

    /** Run, and handed the request on. */
    case Passed = 'passed';

    /** Run, and gave the verdict. */
    case Decided = 'decided';

    /** After the stage that decided: never reached. */
    case NotReached = 'not_reached';
}
