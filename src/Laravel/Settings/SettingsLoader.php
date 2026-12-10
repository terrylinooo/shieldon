<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Settings;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use InvalidArgumentException;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Support\Options;

/**
 * Builds the Settings in force from config/shieldon.php and the stored
 * settings, which it keeps in the cache so a request costs no database
 * read for them. UpdateSettings dispatches SettingsUpdated, whose listener
 * calls forget().
 */
final readonly class SettingsLoader
{
    public const CACHE_KEY = 'shieldon:settings';

    public function __construct(
        private Config $config,
        private SettingsRepository $repository,
        private CacheFactory $caches,
        private SettingsSchema $schema,
    ) {}

    /**
     * @throws InvalidArgumentException when a static or stored value does not fit its setting.
     */
    public function load(): Settings
    {
        return Settings::resolve($this->static(), $this->stored(), $this->schema, 'shieldon.');
    }

    /**
     * The static configuration, config/shieldon.php.
     *
     * @return array<array-key, mixed>
     */
    public function static(): array
    {
        return Options::root($this->config)->all();
    }

    public function forget(): void
    {
        $this->cache()->forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $ttl = $this->options()->int('cache_ttl', 3600);

        if ($ttl < 1) {
            return $this->repository->all();
        }

        $cache = $this->cache();
        $stored = $cache->get(self::CACHE_KEY);

        // Anything but the array written below (a corrupt entry) is read again.
        if (! is_array($stored)) {
            $stored = $this->repository->all();
            $cache->put(self::CACHE_KEY, $stored, $ttl);
        }

        return array_filter($stored, is_string(...), ARRAY_FILTER_USE_KEY);
    }

    private function cache(): Cache
    {
        $store = $this->options()->nullableString('cache_store');

        return $this->caches->store($store === '' ? null : $store);
    }

    private function options(): Options
    {
        return Options::from($this->config, 'settings');
    }
}
