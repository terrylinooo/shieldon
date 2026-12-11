<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Enums\SettingType;

/**
 * Which settings may be edited at run time (stored in a SettingsRepository,
 * for example from the admin panel), and what each accepts.
 *
 * Keys follow the layout of the static configuration (config/shieldon.php
 * in Laravel), so a stored value replaces the static one under the same
 * key. Anything that names a class, a connection, a credential or a route
 * stays static on purpose: a panel must not be able to load code or move
 * data. Apps can add their own settings with with().
 */
final readonly class SettingsSchema
{
    private const NON_BLANK = '/\S/';

    /**
     * @var array<string, Setting>
     */
    private array $settings;

    /**
     * @param  iterable<Setting>  $settings
     * @param  list<array{string, string}>  $ordered  Pairs of integer keys where the first must not exceed the second.
     */
    public function __construct(iterable $settings, private array $ordered = [])
    {
        $byKey = [];

        foreach ($settings as $setting) {
            $byKey[$setting->key] = $setting;
        }

        ksort($byKey, SORT_STRING);
        $this->settings = $byKey;
    }

    /**
     * The settings Shieldon's own stages, pages and listeners read.
     */
    public static function defaults(): self
    {
        $positive = static fn (string $key): Setting => new Setting($key, SettingType::Int, min: 1);
        $limit = static fn (string $key): Setting => new Setting($key, SettingType::NullableInt, min: 1);
        $bool = static fn (string $key): Setting => new Setting($key, SettingType::Bool);
        $fragments = static fn (string $key): Setting => new Setting($key, SettingType::Strings, pattern: self::NON_BLANK);

        return new self([
            new Setting('rules.ip.allow', SettingType::IpRanges),
            new Setting('rules.ip.deny', SettingType::IpRanges),
            $bool('rules.ip.deny_all'),
            $bool('rules.trusted_bots.deny_impostors'),
            $fragments('rules.user_agent.deny'),
            $bool('rules.user_agent.deny_empty'),
            new Setting('rules.header.require', SettingType::Strings, pattern: '/^[A-Za-z0-9-]{1,64}\z/'),
            $fragments('rules.rdns.deny'),
            $bool('rules.rdns.require_hostname'),
            $bool('rules.rdns.require_forward_match'),
            $limit('filters.frequency.per_second'),
            $limit('filters.frequency.per_minute'),
            $limit('filters.frequency.per_hour'),
            $limit('filters.frequency.per_day'),
            $positive('filters.cookie.limit'),
            $positive('filters.cookie.window'),
            $positive('filters.referer.limit'),
            $positive('filters.referer.window'),
            $positive('filters.multi_session.limit'),
            $positive('filters.multi_session.window'),
            $positive('filters.session_limit.limit'),
            $positive('filters.session_limit.period'),
            $limit('bans.temporary_seconds'),
            $bool('bans.escalation.enabled'),
            $positive('bans.escalation.attempts'),
            $positive('bans.escalation.within'),
            $positive('bans.escalation.reset_after'),
            new Setting('captcha.driver', SettingType::String, pattern: '/^[a-z][a-z0-9_]{0,31}\z/'),
            // Not checked here: the pages leave a bad link out and log it, so
            // a typo never turns them into an error page.
            new Setting('pages.contact_url', SettingType::NullableString),
            $bool('pages.show_reason'),
            new Setting('logs.retention_days', SettingType::NullableInt, min: 1, max: PruneExpired::MAX_LOG_DAYS),
            new Setting('notifications.events', SettingType::Strings, choices: ['ban_escalated', 'temporary_ban', 'manual_ban']),
        ], [
            ['bans.escalation.within', 'bans.escalation.reset_after'],
        ]);
    }

    /**
     * This schema with more settings, replacing any with the same key.
     */
    public function with(Setting ...$settings): self
    {
        return new self([...array_values($this->settings), ...$settings], $this->ordered);
    }

    public function has(string $key): bool
    {
        return isset($this->settings[$key]);
    }

    /**
     * @throws InvalidSetting when the key is not an editable setting; it has no key, as there is no such setting.
     */
    public function setting(string $key): Setting
    {
        return $this->settings[$key]
            ?? throw new InvalidSetting(sprintf('"%s" is not a setting that can be changed at run time.', $key));
    }

    /**
     * @return array<string, Setting> Sorted by key.
     */
    public function all(): array
    {
        return $this->settings;
    }

    /**
     * Check the rules that span several settings.
     *
     * @param  callable(string): mixed  $value  Reads the resolved value of a key.
     *
     * @throws InvalidSetting when a rule is broken, keyed by the lower setting.
     */
    public function assertConsistent(callable $value): void
    {
        foreach ($this->ordered as [$lower, $upper]) {
            $low = $value($lower);
            $high = $value($upper);

            if (is_int($low) && is_int($high) && $low > $high) {
                throw new InvalidSetting(sprintf('Setting "%s" must not be greater than "%s".', $lower, $upper), $lower);
            }
        }
    }
}
