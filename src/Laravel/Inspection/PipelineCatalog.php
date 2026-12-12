<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Inspection;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\InvalidComponent;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Enums\StageSource;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Support\InvalidConfig;

/**
 * Which stages the pipeline can run, and in which order it runs them
 * (PipelineLayout): the classes of shieldon.stages, which stay the
 * default order and the only PHP stages an app adds; Shieldon's own
 * stages the configuration leaves out, switched off; and the components
 * built in the panel. What the Rule components page stored over the
 * configuration (pipeline.order, pipeline.enabled, pipeline.disabled)
 * goes over them; see PipelineLayout.
 *
 * Nothing here builds a stage: a stage is described by its class
 * (DescribedStage::describe() is static), so a stage that is switched
 * off never runs its constructor.
 */
final readonly class PipelineCatalog
{
    /**
     * @param  Closure(): ComponentRepository  $components  Resolved only when a layout lists the components,
     *                                                      so stageOf() and a site running none need no database.
     */
    public function __construct(
        private Config $config,
        private Closure $components,
    ) {}

    /**
     * The layout in force under $settings. $components replaces the
     * stored components, to judge a change before it is stored, or to
     * leave out those that do not fit (ComponentRepository::survey()).
     *
     * @param  list<Component>|null  $components
     *
     * @throws InvalidConfig when shieldon.stages is malformed or two stages share an id.
     * @throws InvalidComponent when $components is null and a stored component does not fit.
     */
    public function layout(Settings $settings, ?array $components = null): PipelineLayout
    {
        $configured = array_map(fn (string $class): PipelineEntry => $this->entry($class), $this->classes());
        $builtins = array_map(fn (string $class): PipelineEntry => $this->entry($class), BuiltinStages::CLASSES);
        $panel = array_map(
            static fn (Component $component): PipelineEntry => new PipelineEntry($component->describe(), StageSource::Panel, false, component: $component),
            $components ?? ($this->components)()->all(),
        );

        $this->assertDistinct([...$configured, ...$builtins]);

        return PipelineLayout::arrange(
            $configured,
            $builtins,
            $panel,
            $settings->isStored('pipeline.order') ? $settings->strings('pipeline.order') : null,
            $settings->strings('pipeline.enabled'),
            $settings->strings('pipeline.disabled'),
        );
    }

    /**
     * The layout the firewall runs: the same stages switched on as
     * layout(), but only the components switched on are read and built.
     * A component starts switched off and runs only once
     * pipeline.enabled names it, so a site that runs none reads nothing
     * for them on a request. The panel, the doctor and the System page
     * read layout(), which lists every component.
     *
     * @throws InvalidConfig when shieldon.stages is malformed or two stages share an id.
     * @throws InvalidComponent when a component switched on does not fit.
     */
    public function running(Settings $settings): PipelineLayout
    {
        return $this->layout($settings, $this->switchedOn($settings));
    }

    /**
     * The ids of the components the stored switches turn on.
     *
     * @return list<int>
     */
    public function componentsOn(Settings $settings): array
    {
        $off = array_flip($settings->strings('pipeline.disabled'));
        $ids = [];

        foreach ($settings->strings('pipeline.enabled') as $stageId) {
            $id = Component::idOf($stageId);

            if ($id !== null && ! isset($off[$stageId])) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return list<Component>
     */
    private function switchedOn(Settings $settings): array
    {
        $ids = $this->componentsOn($settings);

        return $ids === [] ? [] : ($this->components)()->only($ids);
    }

    /**
     * The id of the stage whose options a setting is, by the prefixes
     * each stage of the configuration or of Shieldon declares
     * (StageDescription::$settings), or null for any other setting.
     */
    public function stageOf(string $key): ?string
    {
        foreach ([...$this->classes(), ...BuiltinStages::CLASSES] as $class) {
            $stage = $this->describe($class);

            foreach ($stage->settings as $prefix) {
                if (str_starts_with($key, $prefix)) {
                    return $stage->id;
                }
            }
        }

        return null;
    }

    /**
     * What is known of a stage class: its own description, or its class
     * name when it does not describe itself.
     *
     * @param  class-string<Stage>  $class
     *
     * @throws InvalidConfig when a DescribedStage's id does not fit.
     */
    public function describe(string $class): StageDescription
    {
        if (! is_a($class, DescribedStage::class, true)) {
            return StageDescription::forClass($class);
        }

        $stage = $class::describe();

        if (preg_match(StageDescription::ID, $stage->id) !== 1) {
            throw new InvalidConfig(sprintf(
                'shieldon.stages: %s::describe() gives the id "%s"; use lower case letters, digits, "_", "." and "-", starting with a letter.',
                $class,
                $stage->id,
            ));
        }

        return $stage;
    }

    /**
     * The configured classes, each a Stage.
     *
     * @return list<class-string<Stage>>
     *
     * @throws InvalidConfig when shieldon.stages is not a list of Stage class names.
     */
    public function classes(): array
    {
        $classes = $this->config->get('shieldon.stages', []);

        if (! is_array($classes)) {
            throw new InvalidConfig('shieldon.stages must be a list of class names.');
        }

        $list = [];

        foreach ($classes as $class) {
            if (! is_string($class) || ! is_a($class, Stage::class, true)) {
                throw new InvalidConfig(sprintf(
                    'shieldon.stages: %s must be the name of a class implementing %s.',
                    is_string($class) ? $class : get_debug_type($class),
                    Stage::class,
                ));
            }

            $list[] = $class;
        }

        return $list;
    }

    /**
     * @param  class-string<Stage>  $class
     */
    private function entry(string $class): PipelineEntry
    {
        return new PipelineEntry(
            $this->describe($class),
            BuiltinStages::isBuiltin($class) ? StageSource::Builtin : StageSource::App,
            true,
            class: $class,
        );
    }

    /**
     * Two classes must not share an id, or the stored order could not
     * tell them apart. A class listed twice is fine: it runs once.
     *
     * @param  list<PipelineEntry>  $entries
     *
     * @throws InvalidConfig when two classes share an id.
     */
    private function assertDistinct(array $entries): void
    {
        $seen = [];

        foreach ($entries as $entry) {
            $id = $entry->id();
            $other = $seen[$id] ?? null;

            if ($other !== null && $other !== $entry->class) {
                throw new InvalidConfig(sprintf('shieldon.stages: %s and %s both describe themselves as "%s"; give each its own id.', $other, $entry->class, $id));
            }

            $seen[$id] = $entry->class;
        }
    }
}
