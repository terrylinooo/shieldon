<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\PruneExpired;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\ProbePattern;

/**
 * Which settings may be edited at run time (stored in a SettingsRepository,
 * for example from the admin panel), and what each accepts.
 *
 * Keys follow the layout of the static configuration (config/shieldon.php
 * in Laravel), so a stored value replaces the static one under the same
 * key. Anything that names a class, a connection, a file or a route stays
 * static on purpose: a panel must not be able to load code or move data.
 * The edge firewalls' credentials are the one kind of credential that may
 * be stored (SettingType::Secret), sealed, so an administrator can set up
 * an edge without a deploy. Apps can add their own settings with with().
 */
final readonly class SettingsSchema
{
    private const NON_BLANK = '/\S/';

    /**
     * The fields of each built-in edge provider, under
     * edge.providers.<provider>.<field>, as EdgeProviders::fromSettings()
     * reads them (<provider>_<field>).
     */
    public const EDGE_PROVIDERS = [
        'cloudflare' => [
            'api_token' => SettingType::Secret,
            'account_id' => SettingType::NullableString,
            'list_id' => SettingType::NullableString,
        ],
        'aws' => [
            'access_key_id' => SettingType::NullableString,
            'secret_access_key' => SettingType::Secret,
            'session_token' => SettingType::Secret,
            'region' => SettingType::NullableString,
            'scope' => SettingType::NullableString,
            'ipv4_set_name' => SettingType::NullableString,
            'ipv4_set_id' => SettingType::NullableString,
            'ipv6_set_name' => SettingType::NullableString,
            'ipv6_set_id' => SettingType::NullableString,
        ],
        'google' => [
            'credentials' => SettingType::Secret,
            'project_id' => SettingType::NullableString,
            'location' => SettingType::NullableString,
            'ipv4_group' => SettingType::NullableString,
            'ipv6_group' => SettingType::NullableString,
        ],
        'azure' => [
            'tenant_id' => SettingType::NullableString,
            'client_id' => SettingType::NullableString,
            'client_secret' => SettingType::Secret,
            'subscription_id' => SettingType::NullableString,
            'resource_group' => SettingType::NullableString,
            'policy_name' => SettingType::NullableString,
            'policy_type' => SettingType::NullableString,
            'match_variable' => SettingType::NullableString,
            'ipv6' => SettingType::Bool,
        ],
    ];

    /** The most bans pushed to one provider that may be set. */
    public const MAX_EDGE_ENTRIES = 1_000_000;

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
            // How long a client that requests a decoy URL is banned; null or 0 for good.
            new Setting('honeypot.ban_seconds', SettingType::NullableInt, min: 0, max: BanIp::MAX_SECONDS),
            // Whether a browser's request made for another site bans too (Tripwire).
            $bool('honeypot.ban_cross_site'),
            // The scanner probes (ProbeRule): the changes from the
            // catalogue's defaults, groups on by default switched off and
            // groups of DefaultCatalogue::OFF switched on (a name the
            // catalogue lacks changes nothing, so taking a group out of the
            // configuration never breaks the settings; a group it gains
            // keeps its default), the administrator's own patterns and
            // exceptions, and the ban.
            new Setting('probes.disabled_groups', SettingType::Strings, pattern: ProbeCatalogue::GROUP_NAME),
            new Setting('probes.enabled_groups', SettingType::Strings, pattern: ProbeCatalogue::GROUP_NAME),
            new Setting('probes.patterns', SettingType::Strings, pattern: ProbePattern::SYNTAX),
            new Setting('probes.exceptions', SettingType::Strings, pattern: ProbePattern::SYNTAX),
            new Setting('probes.ban_seconds', SettingType::NullableInt, min: 0, max: BanIp::MAX_SECONDS),
            new Setting('probes.ban_after', SettingType::Int, min: 1, max: BanRequest::MAX_AFTER),
            new Setting('probes.ban_window', SettingType::Int, min: 1, max: BanRequest::MAX_WITHIN),
            $bool('probes.ban_cross_site'),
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
            new Setting('notifications.events', SettingType::Strings, choices: ['ban_escalated', 'temporary_ban', 'manual_ban', 'honeypot_ban', 'probe_ban', 'stage_ban']),
            // Not limited to the built-in drivers: the edge setup reports a
            // name it does not know, so a typo never fails a request.
            new Setting('edge.drivers', SettingType::Names),
            $bool('edge.dry_run'),
            new Setting('edge.max_entries', SettingType::Int, min: 1, max: self::MAX_EDGE_ENTRIES),
            new Setting('edge.never_block', SettingType::IpRanges),
            $bool('edge.skip_trusted_bots'),
            $bool('edge.sync_on_change'),
            // The pipeline's order and the stages switched on or off against
            // the configuration (Pipeline\PipelineLayout), stored by the
            // Rule components page. An id only picks among the stages the
            // configuration and the panel offer: none is loaded by its name.
            new Setting('pipeline.order', SettingType::Strings, pattern: StageDescription::ANY_ID),
            new Setting('pipeline.enabled', SettingType::Strings, pattern: StageDescription::ANY_ID),
            new Setting('pipeline.disabled', SettingType::Strings, pattern: StageDescription::ANY_ID),
            ...self::edgeProviders(),
        ], [
            ['bans.escalation.within', 'bans.escalation.reset_after'],
        ]);
    }

    /**
     * The fields of the edge providers. Their values are checked by the
     * drivers when they are built, not here, so a value the drivers read
     * loosely (a scope in lower case) keeps working.
     *
     * @return list<Setting>
     */
    private static function edgeProviders(): array
    {
        $settings = [];

        foreach (self::EDGE_PROVIDERS as $provider => $fields) {
            foreach ($fields as $field => $type) {
                $settings[] = new Setting(sprintf('edge.providers.%s.%s', $provider, $field), $type);
            }
        }

        return $settings;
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
