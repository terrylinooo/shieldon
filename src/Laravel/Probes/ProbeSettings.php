<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Probes;

use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\InvalidProbePattern;
use Shieldon\Core\Probes\ProbePattern;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;

/**
 * The scanner probes' settings as the panel edits them: which group
 * names it offers to switch off and on, and whether a change can be
 * stored.
 */
final class ProbeSettings
{
    /** The settings a change of which recompiles the catalogue. */
    public const KEYS = ['probes.disabled_groups', 'probes.enabled_groups', 'probes.patterns', 'probes.exceptions'];

    /**
     * The choices of probes.disabled_groups (the catalogue's groups on by
     * default) or probes.enabled_groups (those of DefaultCatalogue::OFF
     * the catalogue has), then the names the setting holds that are not
     * among them, so they can be unticked; only those while the catalogue
     * cannot be read (the doctor says why).
     *
     * @param  'disabled_groups'|'enabled_groups'  $setting
     * @return list<string>
     */
    public static function groupChoices(Settings $settings, string $setting): array
    {
        try {
            $held = Options::of($settings, 'probes')->strings($setting);
        } catch (InvalidConfig) {
            return [];
        }

        try {
            $groups = self::switchable((new StageFactory($settings))->probeGroups(), $setting);
        } catch (InvalidConfig) {
            return $held;
        }

        return array_values(array_unique([...$groups, ...$held]));
    }

    /**
     * A change to the groups switched off or on, the patterns or the
     * exceptions must leave a catalogue the stage can build, or every
     * request it inspects would fail: each pattern must parse, a group
     * switched off or on must be one the setting offers, and the whole
     * must compile (at most ProbeCatalogue::MAX_PATTERNS patterns and as
     * many exceptions). UpdateSettings calls it before anything is
     * written.
     *
     * @param  list<string>  $changed
     *
     * @throws InvalidSetting naming the setting at fault.
     */
    public static function assertUsable(Settings $settings, array $changed): void
    {
        $keys = array_values(array_intersect(self::KEYS, $changed));

        if ($keys === []) {
            return;
        }

        $options = Options::of($settings, 'probes');
        $factory = new StageFactory($settings);

        foreach (['probes.patterns' => 'patterns', 'probes.exceptions' => 'exceptions'] as $key => $field) {
            foreach (in_array($key, $keys, true) ? $options->strings($field) : [] as $pattern) {
                try {
                    ProbePattern::parse($pattern);
                } catch (InvalidProbePattern $e) {
                    throw new InvalidSetting(sprintf('Setting "%s": %s', $key, $e->getMessage()), $key, $e);
                }
            }
        }

        foreach (['disabled_groups' => 'the catalogue has no such group on by default', 'enabled_groups' => 'the catalogue has no such group off by default'] as $field => $why) {
            $key = 'probes.'.$field;
            $unknown = in_array($key, $keys, true)
                ? array_diff($options->strings($field), self::switchable($factory->probeGroups(), $field))
                : [];

            if ($unknown !== []) {
                throw new InvalidSetting(sprintf('Setting "%s" does not accept "%s": %s.', $key, implode('", "', $unknown), $why), $key);
            }
        }

        try {
            $factory->probeCatalogue();
        } catch (InvalidConfig $e) {
            $failed = $e->getPrevious();
            $key = $failed instanceof InvalidProbePattern && $failed->inExceptions ? 'probes.exceptions' : 'probes.patterns';
            $key = in_array($key, $keys, true) ? $key : $keys[0];

            throw new InvalidSetting(sprintf('Setting "%s": %s', $key, $e->getMessage()), $key, $e);
        }
    }

    /**
     * The groups of $groups the setting switches: those on by default for
     * disabled_groups, those of DefaultCatalogue::OFF for enabled_groups.
     *
     * @param  array<string, list<string>>  $groups
     * @return list<string>
     */
    private static function switchable(array $groups, string $setting): array
    {
        $names = array_keys($groups);

        return array_values($setting === 'enabled_groups'
            ? array_intersect($names, DefaultCatalogue::OFF)
            : array_diff($names, DefaultCatalogue::OFF));
    }
}
