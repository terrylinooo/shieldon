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
    return LegacyConfig::fromArray($config, SettingsSchema::defaults());
}

/**
 * The config.json 2.x shipped, as its panel wrote it.
 */
function shippedLegacyConfig(): string
{
    return __DIR__.'/Fixtures/shieldon-2x-config.json';
}

it('converts the config.json 2.x shipped', function () {
    $legacy = LegacyConfig::fromJson((string) file_get_contents(shippedLegacyConfig()), SettingsSchema::defaults());

    expect($legacy->settings())->toBe([
        'filters.frequency.per_second' => 2,
        'filters.frequency.per_minute' => 10,
        'filters.frequency.per_hour' => 30,
        'filters.frequency.per_day' => 60,
        'rules.ip.allow' => ['127.0.0.1'],
        'bans.escalation.enabled' => true,
        'bans.escalation.attempts' => 10,
        'bans.escalation.within' => 5,
        'bans.escalation.reset_after' => 1800,
        'notifications.events' => ['ban_escalated'],
        'pages.show_reason' => false,
    ]);

    $notes = implode("\n", $legacy->notes());

    expect($notes)
        ->toContain('components.rdns was on: add Rules\RdnsRule::class')
        ->toContain('www_authenticate: not ported')
        ->toContain('excluded_urls')
        ->toContain('daemon was off')
        ->toContain('no CAPTCHA was on')
        ->not->toContain('$2y$10$')
        ->not->toContain('shieldon_pass');
});

it('stores the converted settings from the command line', function () {
    $this->artisan('shieldon:migrate-config', ['path' => shippedLegacyConfig()])
        ->expectsOutputToContain('filters.frequency.per_minute')
        ->expectsOutputToContain('To do by hand')
        ->expectsOutputToContain('Stored 11 settings.')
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
        'mailgun' => ['enable' => false],
    ]]);

    $notes = implode("\n", $legacy->notes());

    expect($notes)->toContain('messengers (smtp): mail goes through Laravel')
        ->toContain('SHIELDON_NOTIFY_SLACK_WEBHOOK')
        ->toContain('messengers (telegram)')
        ->not->toContain('mailgun')
        ->not->toContain('secret');
});

it('names the proxy headers 2.x read the client IP from', function () {
    $legacy = convertLegacy(['ip_variable_source' => ['REMOTE_ADDR' => false, 'HTTP_CF_CONNECTING_IP' => true]]);

    expect(implode("\n", $legacy->notes()))->toContain('ip_variable_source (HTTP_CF_CONNECTING_IP)');
});
