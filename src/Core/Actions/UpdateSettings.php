<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use Closure;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;

/**
 * An administrator changes settings at run time (the panel's settings
 * page).
 *
 * Only keys of the schema are accepted, each normalized to its type, and
 * the result is resolved over the static configuration before anything is
 * written, so a value that would break the firewall on the next request
 * (a range typed wrong, escalation windows the wrong way round) is refused
 * here instead. What only the framework can tell, such as whether the
 * CAPTCHA driver named exists and has its keys, is left to $check.
 * Forgetting a key brings its static value back.
 */
final readonly class UpdateSettings
{
    /**
     * @param  array<array-key, mixed>  $static  The static configuration the stored settings are layered over.
     * @param  (Closure(Settings, list<string>): void)|null  $check  Called with the settings that would be in force and the keys changed, before anything is written; throws InvalidArgumentException to refuse them.
     */
    public function __construct(
        private SettingsRepository $settings,
        private SettingsSchema $schema,
        private array $static = [],
        private ?EventDispatcherInterface $events = null,
        private ?Closure $check = null,
    ) {}

    /**
     * Store $values and forget $forget, and return the settings now in force.
     *
     * @param  array<array-key, mixed>  $values  New values by dotted key.
     * @param  list<string>  $forget  Keys to remove from the store.
     *
     * @throws InvalidArgumentException when a key is not editable, a value does not fit, or the result is inconsistent
     *                                  (an InvalidSetting naming the setting at fault when there is one), or $check refuses the change.
     */
    public function __invoke(array $values, array $forget = []): Settings
    {
        $normalized = [];

        foreach ($values as $key => $value) {
            $key = (string) $key;
            $normalized[$key] = $this->schema->setting($key)->normalize($value);
        }

        foreach ($forget as $key) {
            $this->schema->setting($key);

            if (array_key_exists($key, $normalized)) {
                throw new InvalidSetting(sprintf('Setting "%s" cannot be both stored and forgotten.', $key), $key);
            }
        }

        $next = array_diff_key(array_replace($this->settings->all(), $normalized), array_flip($forget));
        $resolved = Settings::resolve($this->static, $next, $this->schema);

        if ($normalized === [] && $forget === []) {
            return $resolved;
        }

        if ($this->check !== null) {
            ($this->check)($resolved, array_values(array_unique([...array_keys($normalized), ...$forget])));
        }

        if ($normalized !== []) {
            $this->settings->put($normalized);
        }

        if ($forget !== []) {
            $this->settings->forget(...$forget);
        }

        $this->events?->dispatch(new SettingsUpdated(array_keys($normalized), $forget));

        return $resolved;
    }
}
