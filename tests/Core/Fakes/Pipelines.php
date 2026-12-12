<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\Condition;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\ComponentMatch;
use Shieldon\Core\Enums\ConditionField;
use Shieldon\Core\Enums\ConditionOperator;
use Shieldon\Core\Enums\StageSource;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;

/**
 * Builds pipeline layouts for the tests, as the Laravel catalog does.
 */
final class Pipelines
{
    /**
     * @param  list<class-string|StageDescription>  $configured  Classes, or descriptions of app stages.
     * @param  list<Component>  $components
     * @param  list<string>|null  $order
     * @param  list<string>  $disabled
     * @param  list<string>  $enabled
     */
    public static function layout(array $configured, array $components = [], ?array $order = null, array $disabled = [], array $enabled = []): PipelineLayout
    {
        return PipelineLayout::arrange(
            array_map(self::entry(...), $configured),
            array_map(self::entry(...), BuiltinStages::CLASSES),
            array_map(static fn (Component $component): PipelineEntry => new PipelineEntry($component->describe(), StageSource::Panel, false, component: $component), $components),
            $order,
            $enabled,
            $disabled,
        );
    }

    /**
     * @param  class-string|StageDescription  $stage
     */
    public static function entry(string|StageDescription $stage): PipelineEntry
    {
        if ($stage instanceof StageDescription) {
            return new PipelineEntry($stage, StageSource::App, true);
        }

        $description = is_a($stage, DescribedStage::class, true) ? $stage::describe() : StageDescription::forClass($stage);

        return new PipelineEntry($description, BuiltinStages::isBuiltin($stage) ? StageSource::Builtin : StageSource::App, true, $stage);
    }

    public static function component(int $id, ComponentAction $action = ComponentAction::Deny, string $name = 'Block admin'): Component
    {
        return new Component($id, $name, '', ComponentMatch::All, $action, [
            new Condition(ConditionField::Path, ConditionOperator::Prefix, '/admin'),
        ]);
    }
}
