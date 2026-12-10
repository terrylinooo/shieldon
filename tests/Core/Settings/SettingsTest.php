<?php

declare(strict_types=1);

use Shieldon\Core\Settings\Setting;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Settings\SettingType;

beforeEach(function () {
    $this->schema = SettingsSchema::defaults();
    $this->static = [
        'stages' => ['App\\Stage'],
        'filters' => ['frequency' => ['per_second' => '5', 'per_minute' => 60, 'per_hour' => null]],
        'rules' => ['ip' => ['allow' => ['10.0.0.0/8'], 'deny_all' => 'false']],
        'pages' => ['contact_url' => ''],
    ];
});

it('layers stored settings over the static configuration', function () {
    $settings = Settings::resolve($this->static, [
        'filters.frequency.per_minute' => 30,
        'bans.temporary_seconds' => null,
        'pages.show_reason' => true,
    ], $this->schema);

    expect($settings->get('filters.frequency'))->toBe(['per_second' => 5, 'per_minute' => 30, 'per_hour' => null])
        ->and($settings->get('bans'))->toBe(['temporary_seconds' => null])
        ->and($settings->bool('pages.show_reason', false))->toBeTrue()
        ->and($settings->get('stages'))->toBe(['App\\Stage'])
        ->and($settings->isStored('filters.frequency.per_minute'))->toBeTrue()
        ->and($settings->isStored('filters.frequency.per_second'))->toBeFalse();
});

it('types static values of editable keys, so environment strings work', function () {
    $settings = Settings::resolve($this->static, [], $this->schema);

    expect($settings->nullableInt('filters.frequency.per_second'))->toBe(5)
        ->and($settings->bool('rules.ip.deny_all', true))->toBeFalse()
        ->and($settings->get('pages.contact_url', 'missing'))->toBeNull()
        ->and($settings->strings('rules.ip.allow'))->toBe(['10.0.0.0/8'])
        ->and($settings->get('filters.cookie.limit', 'default'))->toBe('default')
        ->and($settings->section('filters.frequency'))->toHaveKey('per_minute');
});

it('ignores stored keys the schema does not know', function () {
    $settings = Settings::resolve($this->static, ['stages' => ['Evil'], 'old.key' => 1], $this->schema);

    expect($settings->get('stages'))->toBe(['App\\Stage'])
        ->and($settings->get('old'))->toBeNull();
});

it('refuses a stored or static value that does not fit', function (array $static, array $stored) {
    Settings::resolve($static, $stored, $this->schema);
})->throws(InvalidArgumentException::class)->with([
    'stored zero limit' => [[], ['filters.frequency.per_minute' => 0]],
    'stored string list' => [[], ['rules.ip.deny' => 'not a list']],
    'stored bad CIDR' => [[], ['rules.ip.deny' => ['192.0.2.0/33']]],
    'static bool' => [['rules' => ['ip' => ['deny_all' => 'maybe']]], []],
    'static float' => [['filters' => ['cookie' => ['limit' => 1.5]]], []],
    'escalation windows reversed' => [[], ['bans.escalation.within' => 60, 'bans.escalation.reset_after' => 30]],
    'unknown driver name' => [[], ['captcha.driver' => '../evil']],
    'blank fragment' => [[], ['rules.user_agent.deny' => [' ']]],
]);

it('reads typed values and refuses the wrong type', function () {
    $settings = Settings::resolve(['custom' => 'text'], [], $this->schema);

    expect($settings->int('filters.cookie.limit', 5))->toBe(5);

    $settings->int('custom', 1);
})->throws(InvalidArgumentException::class, 'Setting "custom" must be an integer.');

it('lets apps add settings', function () {
    $schema = $this->schema->with(new Setting('app.max_items', SettingType::Int, min: 1, max: 10));

    expect(Settings::resolve([], ['app.max_items' => '7'], $schema)->get('app.max_items'))->toBe(7)
        ->and($schema->has('app.max_items'))->toBeTrue()
        ->and($this->schema->has('app.max_items'))->toBeFalse();

    Settings::resolve([], ['app.max_items' => 11], $schema);
})->throws(InvalidArgumentException::class, 'between 1 and 10');

it('normalizes each type', function (SettingType $type, mixed $in, mixed $out) {
    expect((new Setting('a.b', $type))->normalize($in))->toBe($out);
})->with([
    [SettingType::Bool, 'on', true],
    [SettingType::Bool, '0', false],
    [SettingType::Int, '-3', -3],
    [SettingType::NullableInt, null, null],
    [SettingType::String, 'x', 'x'],
    [SettingType::NullableString, '', null],
    [SettingType::Strings, ['a', 'b'], ['a', 'b']],
    [SettingType::IpRanges, ['2001:db8::/32', '192.0.2.1'], ['2001:db8::/32', '192.0.2.1']],
]);

it('refuses a value of the wrong type', function (SettingType $type, mixed $in, string $message) {
    expect(fn () => (new Setting('a.b', $type))->normalize($in))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'string from an integer' => [SettingType::String, 5, 'Setting "a.b" must be a string of at most 2048 bytes.'],
    'string too long' => [SettingType::String, str_repeat('x', 2049), 'Setting "a.b" must be a string of at most 2048 bytes.'],
    'list with an integer' => [SettingType::Strings, ['a', 5], 'Setting "a.b" must be a string of at most 2048 bytes.'],
]);

it('refuses a list of strings that is not a list', function (mixed $value) {
    Settings::resolve(['custom' => $value], [], $this->schema)->strings('custom');
})->throws(InvalidArgumentException::class, 'Setting "custom" must be a list of strings.')->with([
    'a string' => ['text'],
    'a map' => [['a' => 'b']],
    'a list with a number' => [['a', 1]],
]);

it('accepts only the choices of a setting that lists them', function () {
    $one = new Setting('a.b', SettingType::String, choices: ['one', 'two']);
    $many = new Setting('a.c', SettingType::Strings, choices: ['one', 'two']);

    expect($one->normalize('two'))->toBe('two')
        ->and($many->normalize(['two', 'one']))->toBe(['two', 'one'])
        ->and(fn () => $one->normalize('three'))->toThrow(InvalidArgumentException::class, 'Setting "a.b" does not accept "three".')
        ->and(fn () => $many->normalize(['one', 'three']))->toThrow(InvalidArgumentException::class, 'Setting "a.c" does not accept "three".');
});

it('offers the notification events as choices', function () {
    expect($this->schema->setting('notifications.events')->choices)->toBe(['ban_escalated', 'temporary_ban', 'manual_ban']);
});

it('refuses a key that is not editable', function () {
    $this->schema->setting('stages');
})->throws(InvalidArgumentException::class, 'not a setting that can be changed');
