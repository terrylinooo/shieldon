<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Inspection;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Support\Options;

/**
 * What every change to the pipeline goes through, from the panel or
 * Artisan: one at a time, under a lock in the settings cache store (when
 * it can lock), each judged against the state read inside the lock, so
 * two changes at once cannot each pass the order judge and together
 * store an order it would refuse.
 */
final readonly class PipelineChanges
{
    public const LOCK = 'shieldon:pipeline';

    /** The settings the Rule components page stores over the configuration. */
    public const KEYS = ['pipeline.order', 'pipeline.enabled', 'pipeline.disabled'];

    public function __construct(
        private PipelineCatalog $catalog,
        private SettingsLoader $loader,
        private ComponentRepository $components,
        private CacheFactory $caches,
        private Config $config,
        private int $wait = 5,
    ) {}

    /**
     * Run $work holding the pipeline's lock, waiting up to $wait seconds
     * for it. A store that cannot lock runs it at once.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     *
     * @throws LockTimeoutException when another change holds the lock too long.
     */
    public function locked(Closure $work): mixed
    {
        $name = Options::from($this->config, 'settings')->nullableString('cache_store');
        $store = $this->caches->store($name === '' ? null : $name)->getStore();

        if (! $store instanceof LockProvider) {
            return $work();
        }

        return $store->lock(self::LOCK, 15)->block($this->wait, $work);
    }

    /**
     * The settings in force, the layout under them with every component
     * that fits, and why each stored component that does not fit is left
     * out, by id.
     *
     * @return array{Settings, PipelineLayout, array<int, string>}
     */
    public function current(): array
    {
        $settings = $this->loader->load();
        [$components, $broken] = $this->components->survey();

        return [$settings, $this->catalog->layout($settings, $components), $broken];
    }

    /**
     * A hash of what the Rule components page can change: the settings it
     * stores and every stored component. The page sends it back with a
     * change; one that no longer matches was made against a pipeline
     * someone else has changed since (409).
     */
    public function version(Settings $settings): string
    {
        $stored = [];

        foreach (self::KEYS as $key) {
            $stored[$key] = $settings->isStored($key) ? $settings->strings($key) : null;
        }

        return hash('xxh128', json_encode($stored, JSON_THROW_ON_ERROR).'|'.$this->components->version());
    }

    /**
     * The stages on in $before and off in $after, such as the components
     * a reset switches off (a component is off unless switched on).
     *
     * @return list<string>
     */
    public static function switchedOff(PipelineLayout $before, PipelineLayout $after): array
    {
        return array_values(array_filter(
            array_map(static fn (PipelineEntry $entry): string => $entry->id(), $before->enabled()),
            static fn (string $id): bool => ! $after->isEnabled($id),
        ));
    }

    /**
     * Forget what the Rule components page stored, so the configuration
     * alone decides the order and the switches again. Call it holding
     * the lock.
     *
     * @return array{PipelineLayout, PipelineLayout} The layout before, and after.
     */
    public function reset(UpdateSettings $update): array
    {
        [, $before] = $this->current();
        $update([], self::KEYS);

        return [$before, $before->reset()];
    }

    /**
     * What the audit log keeps of a layout: the order when it moved, and
     * the stages switched against the configuration.
     *
     * @return array{order: list<string>|null, enabled: list<string>, disabled: list<string>}
     */
    public static function audited(PipelineLayout $layout): array
    {
        return ['order' => $layout->moved() ? $layout->ids() : null, ...$layout->overrides()];
    }

    public static function temporaryBans(Settings $settings): bool
    {
        return Options::of($settings, 'bans')->nullableInt('temporary_seconds', 3600) !== null;
    }
}
