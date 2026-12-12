<?php

declare(strict_types=1);

use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Settings\SettingsSchema;

it('describes every built-in stage with its own id, kind, verdicts, cost and options', function (string $class) {
    /** @var class-string<DescribedStage> $class */
    $stage = $class::describe();
    $settings = array_keys(SettingsSchema::defaults()->all());

    expect($stage->id)->toMatch(StageDescription::ID)
        ->and($stage->described)->toBeTrue()
        ->and($stage->kind)->toBe(str_contains($class, '\\Filters\\') ? StageKind::Filter : StageKind::Rule)
        ->and($stage->verdicts)->not->toBe([])
        ->and($stage->cost)->not->toBeNull()
        ->and($stage->description)->not->toBe('')
        ->and($stage->settings)->not->toBe([]);

    // Each prefix names settings there are.
    foreach ($stage->settings as $prefix) {
        expect(array_filter($settings, static fn (string $key): bool => str_starts_with($key, $prefix)))->not->toBe([]);
    }
})->with(BuiltinStages::CLASSES);

it('gives every built-in stage an id of its own', function () {
    $ids = array_map(static fn (string $class): string => $class::describe()->id, BuiltinStages::CLASSES);

    expect(array_unique($ids))->toBe($ids)
        ->and(BuiltinStages::isBuiltin(BuiltinStages::CLASSES[0]))->toBeTrue()
        ->and(BuiltinStages::isBuiltin(stdClass::class))->toBeFalse();
});

it('describes a plain stage by its class', function () {
    $stage = StageDescription::forClass('App\\Firewall\\GeoRule');

    expect($stage->id)->toBe('App\\Firewall\\GeoRule')
        ->and($stage->name)->toBe('GeoRule')
        ->and($stage->described)->toBeFalse()
        ->and($stage->kind)->toBe(StageKind::Custom)
        ->and($stage->blocks())->toBeFalse()
        ->and(StageDescription::shortName('Plain'))->toBe('Plain');
});

it('keeps each verdict once and says what the stage can do', function () {
    $stage = new StageDescription('geo', 'Countries', verdicts: [Action::Deny, Action::Deny, Action::Queue]);

    expect($stage->verdicts)->toBe([Action::Deny, Action::Queue])
        ->and($stage->can(Action::Allow))->toBeFalse()
        ->and($stage->blocks())->toBeTrue();
});

it('falls back to its own name and description where a language has none', function () {
    $stage = new StageDescription('geo', 'Countries', 'Denies countries.', translations: ['zh_TW' => ['name' => '國家']]);

    expect($stage->localized('zh_TW'))->toBe(['name' => '國家', 'description' => 'Denies countries.'])
        ->and($stage->localized('ja'))->toBe(['name' => 'Countries', 'description' => 'Denies countries.']);
});

it('refuses an id, a name or a description that does not fit', function (string $id, string $name, string $description) {
    new StageDescription($id, $name, $description);
})->with([
    'an id with a space' => ['geo rule', 'Geo', ''],
    'an empty id' => ['', 'Geo', ''],
    'a blank name' => ['geo', ' ', ''],
    'a long name' => ['geo', str_repeat('a', 101), ''],
    'a long description' => ['geo', 'Geo', str_repeat('a', 2001)],
])->throws(InvalidArgumentException::class);
