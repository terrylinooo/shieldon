<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Laravel\Settings\SettingsLoader;

/**
 * Writes the new stored settings into the cache as soon as they change,
 * so the next request reads them. Writing them, rather than dropping the
 * entry, keeps a request that read the store before the change from
 * caching the old settings afterwards (see SettingsLoader).
 *
 * It runs synchronously on purpose: a queued refresh would leave the old
 * settings in force until a worker ran.
 */
final readonly class RefreshCachedSettings
{
    public function __construct(private SettingsLoader $settings) {}

    public function handle(SettingsUpdated $event): void
    {
        $this->settings->refresh();
    }
}
