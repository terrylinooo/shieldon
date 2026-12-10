<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

/**
 * Dispatched after stored settings changed (UpdateSettings). Listeners
 * drop cached copies of the settings.
 */
final readonly class SettingsUpdated
{
    /**
     * @param  list<string>  $stored  Keys whose values were stored.
     * @param  list<string>  $forgotten  Keys removed, so their static value applies again.
     */
    public function __construct(
        public array $stored,
        public array $forgotten,
    ) {}
}
