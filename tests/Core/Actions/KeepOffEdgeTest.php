<?php

declare(strict_types=1);

use Shieldon\Core\Actions\KeepOffEdge;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Storage\InMemorySettingsRepository;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->store = new InMemorySettingsRepository;
    $this->events = new RecordingDispatcher;
    $this->keep = new KeepOffEdge(new UpdateSettings(
        $this->store,
        SettingsSchema::defaults(),
        ['edge' => ['never_block' => ['192.0.2.10']]],
        $this->events,
    ));
});

it('adds addresses to never_block, keeping the list in force', function () {
    $list = ($this->keep)(['198.51.100.7', '2001:db8::/48']);

    expect($list)->toBe(['192.0.2.10', '198.51.100.7', '2001:db8::/48'])
        ->and($this->store->all())->toBe(['edge.never_block' => ['192.0.2.10', '198.51.100.7', '2001:db8::/48']])
        ->and($this->events->events)->toEqual([new SettingsUpdated(['edge.never_block'], [])]);
});

it('stores nothing when every address is listed already', function () {
    $list = ($this->keep)(['192.0.2.10/32', '::ffff:192.0.2.10']);

    expect($list)->toBe(['192.0.2.10'])
        ->and($this->store->all())->toBe([])
        ->and($this->events->events)->toBe([]);
});

it('adds an address given twice once', function () {
    expect(($this->keep)(['198.51.100.7', '198.51.100.7/32']))->toBe(['192.0.2.10', '198.51.100.7']);
});

it('refuses what is not an address, storing nothing', function () {
    ($this->keep)(['198.51.100.7', 'nope']);
})->throws(InvalidArgumentException::class);

it('refuses to work over a malformed list in force', function () {
    $keep = new KeepOffEdge(new UpdateSettings(new InMemorySettingsRepository, SettingsSchema::defaults(), ['edge' => ['never_block' => 'nope']]));

    $keep(['198.51.100.7']);
})->throws(InvalidArgumentException::class);
