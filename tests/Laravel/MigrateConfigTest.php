<?php

declare(strict_types=1);

use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Facades\Shieldon;
use Shieldon\Laravel\Settings\LegacyConfig;

/**
 * @param  array<string, mixed>  $config
 */
function legacyConfigFile(array $config): string
{
    $path = tempnam(sys_get_temp_dir(), 'shieldon-2x-');
    file_put_contents($path, json_encode($config));

    return $path;
}

/**
 * @param  array<string, mixed>  $config
 */
function convertLegacy(array $config): LegacyConfig
{
    return LegacyConfig::fromArray($config, app(SettingsSchema::class));
}

/**
 * The config.json 2.x shipped, as its panel wrote it.
 */
function shippedLegacyConfig(): string
{
    return __DIR__.'/Fixtures/shieldon-2x-config.json';
}

it('converts the config.json 2.x shipped', function () {
    $legacy = LegacyConfig::fromJson((string) file_get_contents(shippedLegacyConfig()), app(SettingsSchema::class));

    expect($legacy->settings())->toBe([
        'filters.frequency.per_second' => 2,
        'filters.frequency.per_minute' => 10,
        'filters.frequency.per_hour' => 30,
        'filters.frequency.per_day' => 60,
        'rules.ip.allow' => ['127.0.0.1'],
        'rules.ip.deny' => [],
        'rules.header.require' => [],
        'rules.user_agent.deny_empty' => false,
        'rules.rdns.require_hostname' => false,
        'rules.rdns.require_forward_match' => false,
        'bans.escalation.enabled' => true,
        'bans.escalation.attempts' => 10,
        'bans.escalation.within' => 5,
        'bans.escalation.reset_after' => 1800,
        'notifications.events' => ['ban_escalated', 'approval_requested'],
        'pages.show_reason' => false,
    ]);

    $notes = implode("\n", $legacy->notes());

    expect($notes)
        ->toContain('components.rdns was on: add Rules\RdnsRule::class')
        ->toContain('www_authenticate: not ported')
        ->toContain('excluded_urls')
        ->toContain('daemon was off')
        ->toContain('no CAPTCHA was on')
        ->toContain('bans.escalation.enabled is stored on')
        ->not->toContain('channel_id')
        ->not->toContain('$2y$10$')
        ->not->toContain('shieldon_pass');
});

it('stores the converted settings from the command line', function () {
    $this->artisan('shieldon:migrate-config', ['path' => shippedLegacyConfig()])
        ->expectsOutputToContain('filters.frequency.per_minute')
        ->expectsOutputToContain('To do by hand')
        ->expectsOutputToContain('Stored 16 settings.')
        ->assertSuccessful();

    $settings = Shieldon::settings();

    expect($settings->get('filters.frequency.per_minute'))->toBe(10)
        ->and($settings->isStored('filters.frequency.per_minute'))->toBeTrue()
        ->and($settings->get('rules.ip.allow'))->toBe(['127.0.0.1'])
        ->and($settings->get('bans.escalation.enabled'))->toBeTrue();
});

it('stores nothing on a dry run', function () {
    $this->artisan('shieldon:migrate-config', ['path' => shippedLegacyConfig(), '--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing was stored.')
        ->assertSuccessful();

    expect(app(SettingsRepository::class)->all())->toBe([]);
});

it('refuses a file it cannot read or that is not a 2.x configuration', function (string $content, string $message) {
    $path = tempnam(sys_get_temp_dir(), 'shieldon-2x-');
    file_put_contents($path, $content);

    $this->artisan('shieldon:migrate-config', ['path' => $path])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(app(SettingsRepository::class)->all())->toBe([]);
})->with([
    'not JSON' => ['{"daemon": ', 'The file is not valid JSON'],
    'a list' => ['[1, 2]', 'does not hold a 2.x configuration object'],
]);

it('refuses a path that does not exist', function () {
    $this->artisan('shieldon:migrate-config', ['path' => '/nowhere/config.json'])
        ->expectsOutputToContain('Cannot read "/nowhere/config.json".')
        ->assertFailed();
});

it('stores nothing when the settings together do not hold', function () {
    $path = legacyConfigFile(['record_attempt' => ['detection_period' => 60, 'time_to_reset' => 30]]);

    $this->artisan('shieldon:migrate-config', ['path' => $path])
        ->expectsOutputToContain('Nothing was stored.')
        ->assertFailed();

    expect(app(SettingsRepository::class)->all())->toBe([]);
});

it('says so when nothing maps to a setting', function () {
    $this->artisan('shieldon:migrate-config', ['path' => legacyConfigFile(['admin' => ['user' => 'a', 'pass' => 'b']])])
        ->expectsOutputToContain('Nothing in the file maps to a 3.x setting.')
        ->expectsOutputToContain('the panel has no password of its own')
        ->assertSuccessful();
});

it('turns every frequency limit off when the 2.x filter was off', function () {
    $legacy = convertLegacy(['filters' => ['frequency' => ['enable' => false, 'config' => ['quota_s' => 2, 'quota_m' => 10, 'quota_h' => 30, 'quota_d' => 60]]]]);

    expect($legacy->settings())->toBe([
        'filters.frequency.per_second' => null,
        'filters.frequency.per_minute' => null,
        'filters.frequency.per_hour' => null,
        'filters.frequency.per_day' => null,
    ]);
});

it('leaves the limits a file does not state alone when the 2.x filter was on', function () {
    $legacy = convertLegacy(['filters' => ['frequency' => ['enable' => true, 'config' => ['quota_m' => 10, 'quota_d' => 0]]]]);

    expect($legacy->settings())->toBe([
        'filters.frequency.per_minute' => 10,
        'filters.frequency.per_day' => null,
    ]);
});

it('says how to bring over the crawlers 2.x trusted', function () {
    $legacy = convertLegacy(['components' => ['trusted_bot' => ['enable' => true, 'allowed_list' => [
        ['userAgent' => 'mybot', 'rdns' => '.mybot.example'],
    ]]]]);

    expect(implode("\n", $legacy->notes()))
        ->toContain('components.trusted_bot.allowed_list: add your own crawlers to shieldon.rules.trusted_bots.bots');
});

it('moves the limits of the filters that were on and says to add their stages', function () {
    $legacy = convertLegacy(['filters' => [
        'cookie' => ['enable' => true, 'config' => ['cookie_name' => 'mine', 'cookie_value' => '1', 'quota' => 3]],
        'session' => ['enable' => true, 'config' => ['quota' => 4, 'time_buffer' => 5]],
        'referer' => ['enable' => false, 'config' => ['quota' => 9, 'time_buffer' => 5]],
    ]]);

    expect($legacy->settings())->toBe([
        'filters.cookie.limit' => 3,
        'filters.multi_session.limit' => 4,
    ]);

    $notes = implode("\n", $legacy->notes());

    expect($notes)
        ->toContain('add Filters\CookieFilter::class')
        ->toContain('add Filters\MultiSessionFilter::class')
        ->not->toContain('RefererFilter')
        ->toContain('<x-shieldon::cookie-script />')
        ->toContain('shieldon.filters.cookie.name')
        ->toContain('filters.session.config.time_buffer has no 3.x equivalent');
});

it('reads strict modes as the 3.x options they became', function () {
    $legacy = convertLegacy(['components' => [
        'header' => ['enable' => true, 'strict_mode' => true],
        'user_agent' => ['enable' => true, 'strict_mode' => true],
        'rdns' => ['enable' => true, 'strict_mode' => true],
        'trusted_bot' => ['enable' => false, 'strict_mode' => true, 'allowed_list' => []],
        'ip' => ['enable' => true],
    ]]);

    expect($legacy->settings())->toBe([
        'rules.header.require' => ['Accept', 'Accept-Language', 'Accept-Encoding'],
        'rules.user_agent.deny_empty' => true,
        'rules.rdns.require_hostname' => true,
        'rules.rdns.require_forward_match' => true,
    ])->and(implode("\n", $legacy->notes()))
        ->toContain('components.trusted_bot was off: remove Rules\TrustedBotRule::class');
});

it('moves site-wide IP entries and leaves the others out with a note', function () {
    $legacy = convertLegacy([
        'components' => ['ip' => ['enable' => true]],
        'ip_manager' => [
            ['url' => '/', 'rule' => 'allow', 'ip' => '192.0.2.1'],
            ['url' => '', 'rule' => 'deny', 'ip' => '198.51.100.0/24'],
            ['rule' => 'deny', 'ip' => '2001:db8::/32'],
            ['url' => '/admin/', 'rule' => 'deny', 'ip' => '203.0.113.9'],
            ['url' => '/', 'rule' => 'deny', 'ip' => 'not-an-ip'],
            ['url' => '/', 'rule' => 'maybe', 'ip' => '203.0.113.10'],
        ],
    ]);

    expect($legacy->settings())->toBe([
        'rules.ip.allow' => ['192.0.2.1'],
        'rules.ip.deny' => ['198.51.100.0/24', '2001:db8::/32'],
    ]);

    $notes = implode("\n", $legacy->notes());

    expect($notes)->toContain('ip_manager: 1 entry for a URL other than "/" not moved')
        ->toContain('ip_manager: 2 entries without a valid rule');
});

it('ignores the IP list when the 2.x IP component was off', function () {
    $legacy = convertLegacy([
        'components' => ['ip' => ['enable' => false]],
        'ip_manager' => [['url' => '/', 'rule' => 'deny', 'ip' => '192.0.2.1']],
    ]);

    expect($legacy->settings())->toBe([])
        ->and(implode("\n", $legacy->notes()))
        ->toContain('remove Rules\IpRule::class')
        ->toContain('ip_manager was not moved');
});

it('picks the CAPTCHA driver that was on, without copying its keys', function (array $modules, string $driver) {
    $legacy = convertLegacy(['captcha_modules' => $modules]);

    expect($legacy->settings())->toBe(['captcha.driver' => $driver])
        ->and(implode("\n", $legacy->notes()))->not->toContain('secret-value');
})->with([
    'reCAPTCHA v2' => [['recaptcha' => ['enable' => true, 'config' => ['secret_key' => 'secret-value', 'version' => 'v2']]], 'recaptcha'],
    'reCAPTCHA v3' => [['recaptcha' => ['enable' => true, 'config' => ['secret_key' => 'secret-value', 'version' => 'v3']]], 'recaptcha_v3'],
    'image' => [['image' => ['enable' => true, 'config' => ['type' => 'alnum', 'length' => 4]]], 'image'],
    'both' => [['recaptcha' => ['enable' => true, 'config' => []], 'image' => ['enable' => true]], 'recaptcha'],
]);

it('moves the online limit and says to add its stage', function () {
    $legacy = convertLegacy(['online_session_limit' => ['enable' => true, 'config' => ['count' => 50, 'period' => 600, 'unique_only' => true]]]);

    expect($legacy->settings())->toBe([
        'filters.session_limit.limit' => 50,
        'filters.session_limit.period' => 600,
    ])->and(implode("\n", $legacy->notes()))
        ->toContain('add Filters\SessionLimitFilter::class')
        ->toContain('unique_only has no 3.x equivalent');
});

it('leaves out a value that does not fit its setting, with a note', function () {
    $legacy = convertLegacy(['filters' => ['session' => ['enable' => true, 'config' => ['quota' => 0]]]]);

    expect($legacy->settings())->toBe([])
        ->and(implode("\n", $legacy->notes()))
        ->toContain('Left out: filters.multi_session.limit (from filters.session.config.quota) must be at least 1, 0 given.');
});

it('points enabled messengers at Laravel notifications without copying their secrets', function () {
    $legacy = convertLegacy(['messengers' => [
        'smtp' => ['enable' => true, 'config' => ['pass' => 'smtp-secret']],
        'slack_webhook' => ['enable' => true, 'config' => ['webhook_url' => 'https://hooks.slack.com/secret']],
        'telegram' => ['enable' => true, 'config' => ['api_key' => 'telegram-secret']],
        'line_notify' => ['enable' => true, 'config' => ['access_token' => 'line-secret']],
        'mailgun' => ['enable' => false],
    ]]);

    $notes = implode("\n", $legacy->notes());

    expect($notes)->toContain('messengers (smtp): mail goes through Laravel')
        ->toContain('SHIELDON_NOTIFY_SLACK_WEBHOOK')
        ->toContain('messengers.telegram: set SHIELDON_NOTIFY_TELEGRAM_TOKEN and SHIELDON_NOTIFY_TELEGRAM_CHAT_ID')
        ->toContain('messengers (line_notify): send them through a Laravel notification channel')
        ->not->toContain('mailgun')
        ->not->toContain('secret');
});

it('names the proxy headers 2.x read the client IP from', function () {
    $legacy = convertLegacy(['ip_variable_source' => ['REMOTE_ADDR' => false, 'HTTP_CF_CONNECTING_IP' => true]]);

    expect(implode("\n", $legacy->notes()))->toContain('ip_variable_source (HTTP_CF_CONNECTING_IP)');
});

it('turns strict modes off again when the file turns them off', function () {
    Shieldon::updateSettings([
        'rules.header.require' => ['Accept', 'Accept-Language', 'Accept-Encoding'],
        'rules.user_agent.deny_empty' => true,
        'rules.rdns.require_hostname' => true,
        'rules.rdns.require_forward_match' => true,
    ]);

    $path = legacyConfigFile(['components' => [
        'header' => ['enable' => true, 'strict_mode' => false],
        'user_agent' => ['enable' => true, 'strict_mode' => false],
        'rdns' => ['enable' => true, 'strict_mode' => false],
    ]]);

    $this->artisan('shieldon:migrate-config', ['path' => $path])->assertSuccessful();

    $settings = Shieldon::settings();

    expect($settings->get('rules.header.require'))->toBe([])
        ->and($settings->get('rules.user_agent.deny_empty'))->toBeFalse()
        ->and($settings->get('rules.rdns.require_hostname'))->toBeFalse()
        ->and($settings->get('rules.rdns.require_forward_match'))->toBeFalse();
});

it('leaves a strict mode alone when the file does not state it or its rule was off', function () {
    $legacy = convertLegacy(['components' => [
        'header' => ['enable' => true],
        'user_agent' => ['enable' => false, 'strict_mode' => true],
    ]]);

    expect($legacy->settings())->toBe([]);
});

it('empties the stored IP lists when the file has no site-wide entries', function () {
    Shieldon::updateSettings(['rules.ip.deny' => ['192.0.2.1']]);

    $path = legacyConfigFile(['components' => ['ip' => ['enable' => true]], 'ip_manager' => []]);

    $this->artisan('shieldon:migrate-config', ['path' => $path])->assertSuccessful();

    expect(Shieldon::settings()->get('rules.ip.deny'))->toBe([])
        ->and(Shieldon::settings()->get('rules.ip.allow'))->toBe([]);
});

it('stores the other settings when reCAPTCHA has no keys yet', function () {
    config()->set('shieldon.captcha.drivers.recaptcha.site_key', '');
    config()->set('shieldon.captcha.drivers.recaptcha.secret_key', '');

    $path = legacyConfigFile([
        'captcha_modules' => ['recaptcha' => ['enable' => true, 'config' => ['version' => 'v2']]],
        'dialog_info_disclosure' => ['reason_code' => true],
    ]);

    $this->artisan('shieldon:migrate-config', ['path' => $path])
        ->expectsOutputToContain('Left out: captcha.driver.')
        ->expectsOutputToContain('Stored 1 setting.')
        ->assertSuccessful();

    expect(Shieldon::settings()->isStored('captcha.driver'))->toBeFalse()
        ->and(Shieldon::settings()->get('pages.show_reason'))->toBeTrue();
});

it('stores reCAPTCHA once its keys are set', function () {
    config()->set('shieldon.captcha.drivers.recaptcha.site_key', 'site');
    config()->set('shieldon.captcha.drivers.recaptcha.secret_key', 'secret');

    $path = legacyConfigFile(['captcha_modules' => ['recaptcha' => ['enable' => true, 'config' => ['version' => 'v2']]]]);

    $this->artisan('shieldon:migrate-config', ['path' => $path])
        ->expectsOutputToContain('Stored 1 setting.')
        ->assertSuccessful();

    expect(Shieldon::settings()->get('captcha.driver'))->toBe('recaptcha');
});

it('stores no notification events when the 2.x messenger was off', function () {
    $legacy = convertLegacy(['events' => ['failed_attempts_in_a_row' => ['data_circle' => ['enable' => false, 'messenger' => false]]]]);

    expect($legacy->settings())->toBe([
        'bans.escalation.enabled' => false,
        'notifications.events' => [],
    ])->and(implode("\n", $legacy->notes()))->not->toContain('bans.escalation.enabled is stored on');
});

it('reads 2.x flags written as strings', function () {
    $legacy = convertLegacy([
        'events' => ['failed_attempts_in_a_row' => ['data_circle' => ['enable' => 'true', 'messenger' => '0']]],
        'dialog_info_disclosure' => ['reason_code' => '1'],
    ]);

    expect($legacy->settings())->toBe([
        'bans.escalation.enabled' => true,
        'notifications.events' => [],
        'pages.show_reason' => true,
    ]);
});

it('says what to do instead of the features that were not ported', function () {
    $legacy = convertLegacy([
        'channel_id' => 'blog',
        'driver_type' => 'redis',
        'filters' => ['cookie' => ['enable' => true, 'config' => ['cookie_domain' => '.example.com', 'quota' => 5]]],
        'dialog_ui' => ['lang' => 'en'],
        'loggers' => ['action' => ['enable' => true]],
        'cronjob' => ['reset_circle' => ['enable' => true]],
        'xss_protection' => ['post' => true, 'get' => false],
        'csrf_protection' => ['enable' => true],
        'iptables' => ['enable' => true],
        'events' => ['failed_attempts_in_a_row' => ['system_firewall' => ['enable' => true]]],
    ]);

    expect(implode("\n", $legacy->notes()))
        ->toContain('channel_id (blog): 3.x has no channels')
        ->toContain('driver_type, drivers: rules, logs and settings live in the app\'s database')
        ->toContain('cookie_domain has no 3.x equivalent')
        ->toContain('dialog_ui: the pages are Blade views')
        ->toContain('loggers.action: blocked requests are logged')
        ->toContain('cronjob.reset_circle: schedule php artisan shieldon:prune')
        ->toContain('xss_protection: not ported')
        ->toContain('csrf_protection: not ported')
        ->toContain('iptables, ip6tables: the system firewall bridge was removed')
        ->toContain('system_firewall: the iptables bridge was removed');
});
