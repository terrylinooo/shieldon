<?php

declare(strict_types=1);

namespace Shieldon\Laravel;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Shieldon\Core\Actions\AllowIp;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Actions\RevokeAllow;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Events\ExpiredPruned;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Settings\SettingsLoader;

/**
 * The application's handle on Shieldon, behind the Shieldon facade:
 *
 *     Shieldon::ban('203.0.113.7');
 *     Shieldon::ban('203.0.113.7', seconds: 3600);
 *     Shieldon::unban('203.0.113.7');
 *     Shieldon::allow('198.51.100.4');
 *     Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
 *
 * Each method calls the Core action that the Artisan commands and the
 * admin panel call too, so they behave the same everywhere. Actions are
 * resolved when called: resetting counters builds every stage, which a
 * ban or a settings change has no need for.
 *
 * Settings changed here apply from the next request on; the stages of the
 * current one were built with the settings it started with.
 */
final readonly class Shieldon
{
    public function __construct(private Container $app) {}

    /**
     * Refuse an address, for good or for $seconds.
     *
     * @throws InvalidArgumentException when the IP is not valid or $seconds is not between one and BanIp::MAX_SECONDS (a hundred years).
     */
    public function ban(string $ip, ?int $seconds = null): Rule
    {
        return $this->app->make(BanIp::class)($ip, $seconds);
    }

    /**
     * Lift the ban of an address and, unless told otherwise, start its
     * filter counts over, so its next request goes through. Returns the
     * ban that was lifted, or null when there was none.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function unban(string $ip, bool $resetCounters = true): ?Rule
    {
        $ban = $this->app->make(UnbanIp::class)($ip);

        if ($resetCounters) {
            $this->resetCounters($ip);
        }

        return $ban;
    }

    /**
     * Let an address skip the later stages, for good or for $seconds.
     *
     * @throws InvalidArgumentException when the IP is not valid or $seconds is not between one and AllowIp::MAX_SECONDS (a hundred years).
     */
    public function allow(string $ip, ?int $seconds = null): Rule
    {
        return $this->app->make(AllowIp::class)($ip, $seconds);
    }

    /**
     * Take back the allow of an address. Returns the allow that was
     * deleted, or null when there was none.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function revokeAllow(string $ip): ?Rule
    {
        return $this->app->make(RevokeAllow::class)($ip);
    }

    /**
     * Start the filter counts of an address over.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function resetCounters(string $ip): void
    {
        $this->app->make(ResetCounters::class)($ip);
    }

    /**
     * The stored rule of an address, or null.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function rule(string $ip): ?Rule
    {
        return $this->app->make(RuleRepository::class)->find(IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip)));
    }

    /**
     * Change settings at run time; see Shieldon\Core\Settings\SettingsSchema.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $forget  Keys to bring back to config/shieldon.php.
     *
     * @throws InvalidArgumentException when a key is not editable or a value does not fit.
     */
    public function updateSettings(array $values, array $forget = []): Settings
    {
        return $this->app->make(UpdateSettings::class)($values, $forget);
    }

    /**
     * The settings in force now.
     */
    public function settings(): Settings
    {
        return $this->app->make(SettingsLoader::class)->load();
    }

    /**
     * Delete expired rules and logs older than $logDays (null keeps them).
     */
    public function prune(?int $logDays): ExpiredPruned
    {
        return $this->app->make(PruneExpired::class)($logDays);
    }
}
