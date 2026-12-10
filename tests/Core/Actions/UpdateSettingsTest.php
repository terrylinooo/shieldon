<?php

declare(strict_types=1);

use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Storage\InMemorySettingsRepository;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->store = new InMemorySettingsRepository;
    $this->events = new RecordingDispatcher;
    $this->update = new UpdateSettings(
        $this->store,
        SettingsSchema::defaults(),
        ['bans' => ['escalation' => ['within' => 5, 'reset_after' => 1800]]],
        $this->events,
    );
});

it('stores typed values and returns the settings in force', function () {
    $settings = ($this->update)(['filters.frequency.per_minute' => '30', 'pages.show_reason' => 'true']);

    expect($this->store->all())->toBe(['filters.frequency.per_minute' => 30, 'pages.show_reason' => true])
        ->and($settings->get('filters.frequency.per_minute'))->toBe(30)
        ->and($settings->get('bans.escalation.reset_after'))->toBe(1800)
        ->and($this->events->events)->toEqual([new SettingsUpdated(['filters.frequency.per_minute', 'pages.show_reason'], [])]);
});

it('forgets keys so the static value applies again', function () {
    ($this->update)(['bans.escalation.within' => 10, 'filters.cookie.limit' => 3]);
    $settings = ($this->update)([], ['bans.escalation.within']);

    expect($this->store->all())->toBe(['filters.cookie.limit' => 3])
        ->and($settings->get('bans.escalation.within'))->toBe(5);
});

it('writes nothing when a value is refused', function (array $values, array $forget) {
    $this->store->put(['filters.cookie.limit' => 3]);

    expect(fn () => ($this->update)($values, $forget))->toThrow(InvalidArgumentException::class)
        ->and($this->store->all())->toBe(['filters.cookie.limit' => 3])
        ->and($this->events->events)->toBe([]);
})->with([
    'not editable' => [['stages' => ['Evil']], []],
    'out of range' => [['filters.cookie.limit' => 2, 'filters.cookie.window' => 0], []],
    'inconsistent with the static value' => [['bans.escalation.within' => 3600], []],
    'forget an unknown key' => [[], ['database.connection']],
    'store and forget' => [['filters.cookie.limit' => 4], ['filters.cookie.limit']],
    'a retention beyond a hundred years' => [['logs.retention_days' => 36_501], []],
]);

it('writes nothing and announces nothing when nothing changes', function () {
    $this->store->put(['filters.cookie.limit' => 3]);

    expect(($this->update)([])->get('filters.cookie.limit'))->toBe(3)
        ->and($this->events->events)->toBe([]);
});

it('lets a check refuse the settings before they are written', function () {
    $seen = [];
    $update = new UpdateSettings(
        $this->store,
        SettingsSchema::defaults(),
        [],
        $this->events,
        function (Settings $settings, array $changed) use (&$seen): void {
            $seen[] = $changed;

            if ($settings->get('captcha.driver') === 'nope') {
                throw new InvalidArgumentException('no such driver');
            }
        },
    );

    $update(['captcha.driver' => 'turnstile', 'filters.cookie.limit' => 3]);

    expect(fn () => $update(['captcha.driver' => 'nope']))->toThrow(InvalidArgumentException::class, 'no such driver')
        ->and($this->store->all())->toBe(['captcha.driver' => 'turnstile', 'filters.cookie.limit' => 3])
        ->and($seen)->toBe([['captcha.driver', 'filters.cookie.limit'], ['captcha.driver']])
        ->and($this->events->events)->toHaveCount(1);
});
