<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use InvalidArgumentException;
use Shieldon\Core\Enums\StageKind;

/**
 * The stages of the pipeline in the order they run, each switched on or
 * off: what the configuration gives (the default), with what was stored
 * at run time over it (the settings pipeline.order, pipeline.enabled and
 * pipeline.disabled, which the Rule components page saves).
 *
 * The stored settings hold only what differs from the configuration, so
 * a later change to the configuration still takes effect:
 *
 * - The default order is the configured stages (shieldon.stages), in
 *   their order and switched on; then each built-in stage the
 *   configuration leaves out, switched off, right after the built-in
 *   that comes before it in BuiltinStages::CLASSES; then the components
 *   built in the panel, switched off, before the first filter.
 * - Switches: a stage in pipeline.enabled is on, one in
 *   pipeline.disabled is off (it wins should a stage be in both), and
 *   any other follows the configuration. Adding a built-in to
 *   shieldon.stages switches it on, removing one switches it off, unless
 *   the page switched it the other way.
 * - Order: pipeline.order holds positions only, and is stored only when
 *   it differs from the default. A stage it does not name (a class added
 *   to the configuration, a new component) is put right after the stage
 *   that comes before it in the default order.
 * - An id the stored settings name that no stage has (a class removed
 *   from the configuration, a deleted component) is left out and listed
 *   in $unknown.
 */
final readonly class PipelineLayout
{
    /**
     * Each id's position in the entries.
     *
     * @var array<string, int>
     */
    private array $index;

    /**
     * @param  list<PipelineEntry>  $entries  In the order they run.
     * @param  list<string>  $defaults  The ids in the default order.
     * @param  array<string, bool>  $defaultSwitches  Whether each id is on by default.
     * @param  bool  $stored  Whether anything is stored over the configuration.
     * @param  list<string>  $unknown  Ids the stored settings name that no stage has.
     */
    private function __construct(
        public array $entries,
        public array $defaults,
        private array $defaultSwitches,
        public bool $stored,
        public array $unknown,
    ) {
        $index = [];

        foreach ($entries as $position => $entry) {
            $index[$entry->id()] = $position;
        }

        $this->index = $index;
    }

    /**
     * @param  list<PipelineEntry>  $configured  The configured stages in their order, on (their $enabled is ignored).
     * @param  list<PipelineEntry>  $builtins  Every built-in stage, in the order of BuiltinStages::CLASSES; those configured already are skipped.
     * @param  list<PipelineEntry>  $components  The components built in the panel, by id.
     * @param  list<string>|null  $order  The stored order, or null when none is stored.
     * @param  list<string>  $enabled  The stored ids of the stages switched on over the configuration.
     * @param  list<string>  $disabled  The stored ids of the stages switched off over the configuration.
     */
    public static function arrange(array $configured, array $builtins, array $components, ?array $order = null, array $enabled = [], array $disabled = []): self
    {
        $byId = [];

        foreach ($configured as $entry) {
            $byId[$entry->id()] ??= $entry->switched(true);
        }

        // Each left-out built-in goes right after the built-in before it.
        $after = [];
        $previous = '';

        foreach ($builtins as $entry) {
            $id = $entry->id();

            if (! isset($byId[$id])) {
                $byId[$id] = $entry->switched(false);
                $after[$previous][] = $id;
            }

            $previous = $id;
        }

        $defaults = self::followers($after, '');
        $listed = [];

        foreach ($configured as $entry) {
            if (! isset($listed[$entry->id()])) {
                $listed[$entry->id()] = true;
                array_push($defaults, $entry->id(), ...self::followers($after, $entry->id()));
            }
        }

        $firstFilter = null;

        foreach ($defaults as $position => $id) {
            if ($byId[$id]->stage->kind === StageKind::Filter) {
                $firstFilter = $position;
                break;
            }
        }

        $new = [];

        foreach ($components as $entry) {
            if (! isset($byId[$entry->id()])) {
                $byId[$entry->id()] = $entry->switched(false);
                $new[] = $entry->id();
            }
        }

        array_splice($defaults, $firstFilter ?? count($defaults), 0, $new);

        $switches = array_map(static fn (PipelineEntry $entry): bool => $entry->enabled, $byId);

        return self::merge($byId, $defaults, $switches, $order, $enabled, $disabled);
    }

    /**
     * This layout in another order and with other switches, as the
     * Rule components page saves it: $order must name every stage once, and
     * $disabled only stages there are. Every stage not in $disabled is on.
     *
     * @param  list<mixed>  $order
     * @param  list<mixed>  $disabled
     *
     * @throws InvalidArgumentException when $order is not every stage once, or $disabled names a stage there is not.
     */
    public function rearranged(array $order, array $disabled): self
    {
        $strings = array_values(array_filter($order, is_string(...)));
        $off = array_values(array_filter($disabled, is_string(...)));
        $given = array_flip($strings);

        if (count($strings) !== count($order) || count($given) !== count($order) || count($given) !== count($this->index)
            || array_diff_key($given, $this->index) !== []) {
            throw new InvalidArgumentException('The order must name every stage of the pipeline once.');
        }

        if (count($off) !== count($disabled) || array_diff_key(array_flip($off), $this->index) !== []) {
            throw new InvalidArgumentException('Only a stage of the pipeline can be switched off.');
        }

        $byId = [];

        foreach ($this->entries as $entry) {
            $byId[$entry->id()] = $entry;
        }

        $offSet = array_flip($off);
        $on = [];
        $offOverrides = [];

        foreach ($this->defaultSwitches as $id => $default) {
            $wanted = ! isset($offSet[$id]);

            if ($wanted && ! $default) {
                $on[] = $id;
            } elseif (! $wanted && $default) {
                $offOverrides[] = $id;
            }
        }

        return self::merge($byId, $this->defaults, $this->defaultSwitches, $strings === $this->defaults ? null : $strings, $on, $offOverrides);
    }

    /**
     * The layout the configuration gives on its own, with nothing stored.
     */
    public function reset(): self
    {
        $byId = [];

        foreach ($this->entries as $entry) {
            $byId[$entry->id()] = $entry;
        }

        return self::merge($byId, $this->defaults, $this->defaultSwitches, null, [], []);
    }

    /**
     * The built-ins that go after $id, each followed by its own.
     *
     * @param  array<string, list<string>>  $after
     * @return list<string>
     */
    private static function followers(array $after, string $id): array
    {
        $ids = [];

        foreach ($after[$id] ?? [] as $next) {
            array_push($ids, $next, ...self::followers($after, $next));
        }

        return $ids;
    }

    /**
     * @param  array<string, PipelineEntry>  $byId
     * @param  list<string>  $defaults
     * @param  array<string, bool>  $switches
     * @param  list<string>|null  $order
     * @param  list<string>  $enabled
     * @param  list<string>  $disabled
     */
    private static function merge(array $byId, array $defaults, array $switches, ?array $order, array $enabled, array $disabled): self
    {
        $ids = [];
        $seen = [];
        $unknown = [];

        foreach ($order ?? [] as $id) {
            if (! isset($byId[$id])) {
                $unknown[$id] = true;
            } elseif (! isset($seen[$id])) {
                $seen[$id] = true;
                $ids[] = $id;
            }
        }

        // A stage the stored order does not name goes right after the
        // stage before it in the default order (first when none is).
        $follow = [];
        $anchor = '';

        foreach ($defaults as $id) {
            if (isset($seen[$id])) {
                $anchor = $id;
            } else {
                $follow[$anchor][] = $id;
            }
        }

        $merged = $follow[''] ?? [];

        foreach ($ids as $id) {
            $merged[] = $id;
            array_push($merged, ...($follow[$id] ?? []));
        }

        $on = array_flip($enabled);
        $off = array_flip($disabled);

        foreach ([...$enabled, ...$disabled] as $id) {
            if (! isset($byId[$id])) {
                $unknown[$id] = true;
            }
        }

        $entries = array_map(static fn (string $id): PipelineEntry => $byId[$id]->switched(match (true) {
            isset($off[$id]) => false,
            isset($on[$id]) => true,
            default => $switches[$id],
        }), $merged);

        return new self($entries, $defaults, $switches, $order !== null || $enabled !== [] || $disabled !== [], array_map(strval(...), array_keys($unknown)));
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->index);
    }

    /**
     * The stages switched on, in the order they run.
     *
     * @return list<PipelineEntry>
     */
    public function enabled(): array
    {
        return array_values(array_filter($this->entries, static fn (PipelineEntry $entry): bool => $entry->enabled));
    }

    public function find(string $id): ?PipelineEntry
    {
        return isset($this->index[$id]) ? $this->entries[$this->index[$id]] : null;
    }

    public function isEnabled(string $id): bool
    {
        return $this->find($id)->enabled ?? false;
    }

    /**
     * Whether the order differs from the default one.
     */
    public function moved(): bool
    {
        return $this->ids() !== $this->defaults;
    }

    /**
     * The stages switched the other way than the configuration has them.
     *
     * @return array{enabled: list<string>, disabled: list<string>}
     */
    public function overrides(): array
    {
        $overrides = ['enabled' => [], 'disabled' => []];

        foreach ($this->entries as $entry) {
            if ($entry->enabled !== $this->defaultSwitches[$entry->id()]) {
                $overrides[$entry->enabled ? 'enabled' : 'disabled'][] = $entry->id();
            }
        }

        return $overrides;
    }

    /**
     * Whether the order or a switch differs from what the configuration
     * gives on its own.
     */
    public function differsFromDefault(): bool
    {
        return $this->moved() || $this->overrides() !== ['enabled' => [], 'disabled' => []];
    }

    /**
     * The settings that store this layout over the configuration: the
     * order when it differs from the default, and the switches that
     * differ. What does not differ is forgotten, so it follows the
     * configuration again.
     *
     * @return array{values: array<string, list<string>>, forget: list<string>}
     */
    public function toSettings(): array
    {
        $overrides = $this->overrides();
        $values = [];
        $forget = [];

        foreach (['pipeline.order' => $this->moved() ? $this->ids() : [], 'pipeline.enabled' => $overrides['enabled'], 'pipeline.disabled' => $overrides['disabled']] as $key => $ids) {
            if ($ids === []) {
                $forget[] = $key;
            } else {
                $values[$key] = $ids;
            }
        }

        return ['values' => $values, 'forget' => $forget];
    }
}
