<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * Runs stages in order until one returns a verdict.
 *
 * A visitor that passes every stage is allowed.
 */
final readonly class InspectionPipeline
{
    /**
     * @var list<Stage>
     */
    private array $stages;

    /**
     * @param  iterable<Stage>  $stages
     */
    public function __construct(iterable $stages = [])
    {
        $list = [];

        foreach ($stages as $stage) {
            $list[] = $stage;
        }

        $this->stages = $list;
    }

    public function inspect(Visitor $visitor): Verdict
    {
        foreach ($this->stages as $stage) {
            $verdict = $stage->inspect($visitor);

            if ($verdict !== null) {
                return $verdict;
            }
        }

        return Verdict::allow();
    }
}
