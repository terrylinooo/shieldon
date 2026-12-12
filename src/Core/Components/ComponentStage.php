<?php

declare(strict_types=1);

namespace Shieldon\Core\Components;

use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Runs a component built in the panel as a stage of the pipeline. A
 * request that matches it gets the component's action, with the reason
 * Reason::CustomRule and the component's name as the detail, so the logs
 * say which component decided. Anything else goes on to the next stage.
 *
 * Its conditions were checked and their ranges parsed when the Component
 * was made, so inspecting costs only the comparisons.
 */
final readonly class ComponentStage implements Stage
{
    public function __construct(public Component $component) {}

    public function inspect(Visitor $visitor): ?Verdict
    {
        if (! $this->component->matches($visitor)) {
            return null;
        }

        $name = $this->component->name;

        return match ($this->component->action) {
            ComponentAction::Allow => Verdict::allow(Reason::CustomRule, $name),
            ComponentAction::Deny => Verdict::deny(Reason::CustomRule, $name),
            ComponentAction::Challenge => Verdict::challenge(Reason::CustomRule, $name),
        };
    }
}
