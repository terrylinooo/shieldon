<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Settings;

use Illuminate\Support\Arr;
use InvalidArgumentException;
use JsonException;
use Shieldon\Core\Net\IpRange;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\SettingsSchema;

/**
 * A 2.x config.json (the file the 2.x panel wrote) read as 3.x settings.
 *
 * Everything 2.x kept that 3.x edits at run time becomes a setting under its
 * SettingsSchema key; each value is checked against its setting, and one
 * that does not fit is left out with a note. Everything else (which stages
 * run, credentials, storage, features that were not ported) becomes a note
 * saying what to do in config/shieldon.php, .env or the app instead. A
 * missing section keeps the 3.x value: only what the file says is moved.
 * What the file says is moved both ways: a filter, strict mode or option
 * the file turns off is stored off, and the IP lists are stored even when
 * empty. The one exception is the CAPTCHA: with none on in 2.x no driver
 * is stored, so a driver stored by an earlier run (or in the panel) stays.
 *
 * Secrets in the file (passwords, API keys, webhook URLs) never appear in
 * the settings or the notes.
 */
final class LegacyConfig
{
    /** The headers 2.x strict mode required of every request. */
    private const STRICT_HEADERS = ['Accept', 'Accept-Language', 'Accept-Encoding'];

    /** 2.x messengers that send mail, and those Laravel has no built-in channel for. */
    private const MAIL_MESSENGERS = ['sendgrid', 'mailgun', 'smtp', 'native_php_mail'];

    /**
     * @var array<string, mixed>
     */
    private array $settings = [];

    /**
     * @var list<string>
     */
    private array $notes = [];

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function __construct(private readonly array $config, private readonly SettingsSchema $schema)
    {
        $this->filters();
        $this->components();
        $this->captcha();
        $this->onlineLimit();
        $this->escalation();
        $this->pages();
        $this->messengers();
        $this->unported();
    }

    /**
     * @throws InvalidArgumentException when $json is not a JSON object.
     */
    public static function fromJson(string $json, SettingsSchema $schema): self
    {
        try {
            $config = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException(sprintf('The file is not valid JSON: %s.', $e->getMessage()), 0, $e);
        }

        if (! is_array($config) || ($config !== [] && array_is_list($config))) {
            throw new InvalidArgumentException('The file does not hold a 2.x configuration object.');
        }

        return self::fromArray($config, $schema);
    }

    /**
     * @param  array<array-key, mixed>  $config  A decoded 2.x config.json.
     */
    public static function fromArray(array $config, SettingsSchema $schema): self
    {
        return new self($config, $schema);
    }

    /**
     * The settings to store, by SettingsSchema key, each already normalized.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * What could not be moved into a setting, and what to do about it.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return $this->notes;
    }

    private function filters(): void
    {
        if ($this->has('filters.frequency.enable')) {
            $enabled = $this->flag('filters.frequency.enable');

            foreach (['s' => 'per_second', 'm' => 'per_minute', 'h' => 'per_hour', 'd' => 'per_day'] as $unit => $key) {
                $quota = $this->get('filters.frequency.config.quota_'.$unit);

                if ($enabled && $quota === null) {
                    continue;
                }

                // 2.x had no way to turn one limit off; 0 did nothing useful.
                $this->set('filters.frequency.'.$key, $enabled && $quota !== 0 && $quota !== '0' ? $quota : null, 'filters.frequency.config.quota_'.$unit);
            }
        }

        $filters = [
            'cookie' => ['cookie', 'CookieFilter'],
            'referer' => ['referer', 'RefererFilter'],
            'session' => ['multi_session', 'MultiSessionFilter'],
        ];

        foreach ($filters as $legacy => [$key, $class]) {
            if (! $this->flag("filters.$legacy.enable")) {
                continue;
            }

            $this->set("filters.$key.limit", $this->get("filters.$legacy.config.quota"), "filters.$legacy.config.quota");
            $this->note(sprintf('filters.%s was on: add Filters\%s::class to shieldon.stages.', $legacy, $class));
        }

        if ($this->flag('filters.cookie.enable')) {
            $this->note('filters.cookie: put <x-shieldon::cookie-script /> in your layout, which sets the cookie the filter checks.');

            $name = $this->get('filters.cookie.config.cookie_name');
            $value = $this->get('filters.cookie.config.cookie_value');

            $domain = $this->get('filters.cookie.config.cookie_domain');

            if (is_string($domain) && $domain !== '') {
                $this->note('filters.cookie.config.cookie_domain has no 3.x equivalent: the script sets the cookie for the current host, so include <x-shieldon::cookie-script /> on every host the filter protects.');
            }

            if (($name !== null && $name !== 'ssjd') || ($value !== null && (string) $value !== '1')) {
                $this->note('filters.cookie: the cookie name and value are static; set shieldon.filters.cookie.name and .value in config/shieldon.php.');
            }
        }

        foreach (['referer', 'session'] as $legacy) {
            if ($this->flag("filters.$legacy.enable") && $this->has("filters.$legacy.config.time_buffer")) {
                $this->note(sprintf('filters.%s.config.time_buffer has no 3.x equivalent: the filter counts every request in its window.', $legacy));
            }
        }
    }

    private function components(): void
    {
        $stages = [
            'ip' => 'Rules\IpRule',
            'trusted_bot' => 'Rules\TrustedBotRule',
            'header' => 'Rules\HeaderRule',
            'user_agent' => 'Rules\UserAgentRule',
        ];

        foreach ($stages as $component => $class) {
            if ($this->has("components.$component.enable") && ! $this->flag("components.$component.enable")) {
                $this->note(sprintf('components.%s was off: remove %s::class from shieldon.stages.', $component, $class));
            }
        }

        if ($this->flag('components.rdns.enable')) {
            $this->note('components.rdns was on: add Rules\RdnsRule::class to shieldon.stages (read the note on DNS lookups in config/shieldon.php first).');
        }

        if ($this->flag('components.ip.enable') && $this->has('ip_manager')) {
            $this->ipManager();
        } elseif (is_array($this->get('ip_manager')) && $this->get('ip_manager') !== []) {
            $this->note('ip_manager was not moved: 2.x ignored it while components.ip was off.');
        }

        // A strict mode the file states is moved either way, so turning it
        // off in 2.x also turns the 3.x options off.
        if ($this->flag('components.header.enable') && $this->has('components.header.strict_mode')) {
            $strict = $this->flag('components.header.strict_mode');
            $this->set('rules.header.require', $strict ? self::STRICT_HEADERS : [], 'components.header.strict_mode');
        }

        if ($this->flag('components.user_agent.enable') && $this->has('components.user_agent.strict_mode')) {
            $this->set('rules.user_agent.deny_empty', $this->flag('components.user_agent.strict_mode'), 'components.user_agent.strict_mode');
        }

        if ($this->flag('components.rdns.enable') && $this->has('components.rdns.strict_mode')) {
            $strict = $this->flag('components.rdns.strict_mode');
            $this->set('rules.rdns.require_hostname', $strict, 'components.rdns.strict_mode');
            $this->set('rules.rdns.require_forward_match', $strict, 'components.rdns.strict_mode');
        }

        $bots = $this->get('components.trusted_bot.allowed_list');

        if (is_array($bots) && $bots !== []) {
            $this->note('components.trusted_bot.allowed_list: add your own crawlers to shieldon.rules.trusted_bots.bots as \'name\' => [\'user_agents\' => [...], \'domains\' => [...]].');
        }
    }

    /**
     * 2.x applied an entry to the URLs starting with its "url"; 3.x lists
     * apply to every URL, so only site-wide entries are moved.
     */
    private function ipManager(): void
    {
        $lists = ['allow' => [], 'deny' => []];
        $scoped = 0;
        $invalid = 0;

        foreach ((array) $this->get('ip_manager') as $entry) {
            $rule = is_array($entry) ? ($entry['rule'] ?? null) : null;

            if (! is_array($entry) || ! is_string($rule) || ! isset($lists[$rule])) {
                $invalid++;

                continue;
            }

            if (! in_array($entry['url'] ?? null, [null, '', '/'], true)) {
                $scoped++;

                continue;
            }

            $ip = $entry['ip'] ?? null;

            try {
                IpRange::parse(is_string($ip) ? $ip : '');
            } catch (InvalidArgumentException) {
                $invalid++;

                continue;
            }

            $lists[$rule][] = $ip;
        }

        // Both lists are stored, empty ones too, so an entry removed from
        // the file is removed from the stored list on the next run.
        foreach ($lists as $rule => $ips) {
            $this->set('rules.ip.'.$rule, array_values(array_unique($ips)), 'ip_manager');
        }

        if ($scoped > 0) {
            $this->note(sprintf('ip_manager: %d %s for a URL other than "/" not moved; 3.x lists apply to the whole site, so put the shieldon middleware with its own rules on those routes instead.', $scoped, $scoped === 1 ? 'entry' : 'entries'));
        }

        if ($invalid > 0) {
            $this->note(sprintf('ip_manager: %d %s without a valid rule and IP address or range left out.', $invalid, $invalid === 1 ? 'entry' : 'entries'));
        }
    }

    private function captcha(): void
    {
        $recaptcha = $this->flag('captcha_modules.recaptcha.enable');
        $image = $this->flag('captcha_modules.image.enable');

        if ($recaptcha) {
            $v3 = $this->get('captcha_modules.recaptcha.config.version') === 'v3';
            $this->set('captcha.driver', $v3 ? 'recaptcha_v3' : 'recaptcha', 'captcha_modules.recaptcha');
            $this->note('captcha_modules.recaptcha: set RECAPTCHA_SITE_KEY and RECAPTCHA_SECRET_KEY in .env (the keys are not copied).');

            if ($image) {
                $this->note('captcha_modules: both reCAPTCHA and the image CAPTCHA were on; 3.x shows one, reCAPTCHA.');
            }
        } elseif ($image) {
            $this->set('captcha.driver', 'image', 'captcha_modules.image');

            $length = $this->get('captcha_modules.image.config.length');

            if ($length !== null && (int) $length !== 6) {
                $this->note('captcha_modules.image.config.length is static: set shieldon.captcha.drivers.image.length (4 to 12) in config/shieldon.php.');
            }
        } elseif ($this->has('captcha_modules')) {
            $this->note('captcha_modules: no CAPTCHA was on, so a challenged visitor could only wait; 3.x always offers one (shieldon.captcha.driver, the image CAPTCHA by default).');
        }
    }

    private function onlineLimit(): void
    {
        if (! $this->flag('online_session_limit.enable')) {
            return;
        }

        $this->set('filters.session_limit.limit', $this->get('online_session_limit.config.count'), 'online_session_limit.config.count');
        $this->set('filters.session_limit.period', $this->get('online_session_limit.config.period'), 'online_session_limit.config.period');
        $this->note('online_session_limit was on: add Filters\SessionLimitFilter::class to shieldon.stages.');

        if ($this->flag('online_session_limit.config.unique_only')) {
            $this->note('online_session_limit.config.unique_only has no 3.x equivalent: visitors are counted by session.');
        }
    }

    private function escalation(): void
    {
        $circle = 'events.failed_attempts_in_a_row.data_circle';

        if ($this->has("$circle.enable")) {
            $this->set('bans.escalation.enabled', $this->flag("$circle.enable"), "$circle.enable");

            if ($this->flag("$circle.enable")) {
                $this->note(sprintf('%s.enable was on, so bans.escalation.enabled is stored on: a visitor who keeps requesting while banned is banned for good. Read its note in config/shieldon.php (shared IPs, reloads of the challenge page) and turn it off in the panel if that is too strict.', $circle));
            }
        }

        if ($this->has("$circle.buffer")) {
            $this->set('bans.escalation.attempts', $this->get("$circle.buffer"), "$circle.buffer");
        }

        if ($this->has('record_attempt.detection_period')) {
            $this->set('bans.escalation.within', $this->get('record_attempt.detection_period'), 'record_attempt.detection_period');
        }

        if ($this->has('record_attempt.time_to_reset')) {
            $this->set('bans.escalation.reset_after', $this->get('record_attempt.time_to_reset'), 'record_attempt.time_to_reset');
        }

        // 2.x sent a message only on this event, so the file's choice is
        // the whole list: messenger off stores no events at all, which
        // also replaces events listed in config/shieldon.php. On, it keeps
        // 3.x's other default, approval requests, which 2.x did not have.
        if ($this->has("$circle.messenger")) {
            $this->set('notifications.events', $this->flag("$circle.messenger") ? ['ban_escalated', 'approval_requested'] : [], "$circle.messenger");
        }

        if ($this->flag('events.failed_attempts_in_a_row.system_firewall.enable')) {
            $this->note('events.failed_attempts_in_a_row.system_firewall: the iptables bridge was removed; a ban stays in the firewall\'s rule table (README, "Blocking on the server with fail2ban").');
        }
    }

    private function pages(): void
    {
        if ($this->has('dialog_info_disclosure.reason_code')) {
            $this->set('pages.show_reason', $this->flag('dialog_info_disclosure.reason_code'), 'dialog_info_disclosure.reason_code');
        }

        if (is_array($this->get('dialog_ui'))) {
            $this->note('dialog_ui: the pages are Blade views now; php artisan vendor:publish --tag=shieldon-views to change their look. They follow the app\'s locale.');
        }
    }

    private function messengers(): void
    {
        $mail = [];
        $slack = false;
        $telegram = false;
        $other = [];

        foreach ((array) $this->get('messengers') as $name => $messenger) {
            if (! is_array($messenger) || ! $this->truthy($messenger['enable'] ?? false)) {
                continue;
            }

            match (true) {
                in_array($name, self::MAIL_MESSENGERS, true) => $mail[] = (string) $name,
                $name === 'slack_webhook' => $slack = true,
                $name === 'telegram' => $telegram = true,
                default => $other[] = (string) $name,
            };
        }

        if ($mail !== []) {
            $this->note(sprintf('messengers (%s): mail goes through Laravel\'s mailer now; set SHIELDON_NOTIFY_MAIL in .env and configure config/mail.php.', implode(', ', $mail)));
        }

        if ($slack) {
            $this->note('messengers.slack_webhook: set SHIELDON_NOTIFY_SLACK_WEBHOOK in .env (the URL is not copied).');
        }

        if ($telegram) {
            $this->note('messengers.telegram: set SHIELDON_NOTIFY_TELEGRAM_TOKEN and SHIELDON_NOTIFY_TELEGRAM_CHAT_ID in .env (the token and channel are not copied).');
        }

        if ($other !== []) {
            $this->note(sprintf('messengers (%s): send them through a Laravel notification channel; see shieldon.notifications in config/shieldon.php.', implode(', ', $other)));
        }
    }

    private function unported(): void
    {
        if ($this->has('daemon') && ! $this->flag('daemon')) {
            $this->note('daemon was off: set SHIELDON_ENABLED=false in .env to keep the firewall off.');
        }

        if ($this->has('admin')) {
            $this->note('admin: the panel has no password of its own; it lets in the users the viewShieldon gate allows (see shieldon.panel).');
        }

        $channel = $this->get('channel_id');

        if (is_string($channel) && $channel !== '') {
            $this->note(sprintf('channel_id (%s): 3.x has no channels; give each site its own tables (shieldon.database.tables) and its own cache store or cache prefix (shieldon.counters.cache_store, config/cache.php).', $channel));
        }

        if ($this->has('driver_type') || $this->has('drivers')) {
            $this->note('driver_type, drivers: rules, logs and settings live in the app\'s database (shieldon.database) and counters in its cache (shieldon.counters); 2.x data is not imported.');
        }

        if ($this->flag('loggers.action.enable')) {
            $this->note('loggers.action: blocked requests are logged to the shieldon_logs table by a queued job (shieldon.logs).');
        }

        if ($this->flag('cronjob.reset_circle.enable')) {
            $this->note('cronjob.reset_circle: schedule php artisan shieldon:prune instead; counters expire on their own.');
        }

        $sources = array_keys(array_filter((array) $this->get('ip_variable_source'), $this->truthy(...)));

        if (array_diff($sources, ['REMOTE_ADDR']) !== []) {
            $this->note(sprintf('ip_variable_source (%s): Shieldon reads Request::ip(); list your proxies or CDN in Laravel\'s TrustProxies middleware.', implode(', ', $sources)));
        }

        $excluded = array_filter(array_column(array_filter((array) $this->get('excluded_urls'), 'is_array'), 'url'));

        if ($excluded !== []) {
            $this->note('excluded_urls: leave the shieldon middleware off those routes instead.');
        }

        $xss = array_filter((array) $this->get('xss_protection'), $this->truthy(...));

        if ($xss !== []) {
            $this->note('xss_protection: not ported; Blade escapes output, and input filtering belongs in validation.');
        }

        if ($this->flag('csrf_protection.enable')) {
            $this->note('csrf_protection: not ported; Laravel\'s web middleware checks CSRF tokens.');
        }

        if (is_array($this->get('www_authenticate')) && $this->get('www_authenticate') !== []) {
            $this->note('www_authenticate: not ported; protect those routes with Laravel\'s auth.basic middleware (the hashed passwords are not copied).');
        }

        if ($this->flag('iptables.enable') || $this->flag('ip6tables.enable')) {
            $this->note('iptables, ip6tables: the system firewall bridge was removed; on a server reached directly, let fail2ban read a log of bans (README, "Blocking on the server with fail2ban").');
        }
    }

    /**
     * Store a value under a setting, or leave it out with a note when it
     * does not fit.
     */
    private function set(string $key, mixed $value, string $from): void
    {
        try {
            $this->settings[$key] = $this->schema->setting($key)->normalize($value, sprintf('%s (from %s)', $key, $from));
        } catch (InvalidSetting $e) {
            unset($this->settings[$key]);
            $this->note('Left out: '.$e->getMessage());
        }
    }

    private function note(string $note): void
    {
        $this->notes[] = $note;
    }

    private function has(string $path): bool
    {
        return Arr::has($this->config, $path);
    }

    private function get(string $path): mixed
    {
        return Arr::get($this->config, $path);
    }

    private function flag(string $path): bool
    {
        return $this->truthy($this->get($path));
    }

    private function truthy(mixed $value): bool
    {
        return $value === true || $value === 1 || (is_string($value) && filter_var($value, FILTER_VALIDATE_BOOL));
    }
}
