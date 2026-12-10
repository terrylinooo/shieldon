<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Laravel\Settings\SettingsLoader;

/**
 * Drops the cached stored settings as soon as they change, so the next
 * request reads the new ones. It runs synchronously on purpose: a queued
 * cache flush would leave the old settings in force until a worker ran.
 */
final readonly class ForgetCachedSettings
{
    public function __construct(private SettingsLoader $settings) {}

    public function handle(SettingsUpdated $event): void
    {
        $this->settings->forget();
    }
}
