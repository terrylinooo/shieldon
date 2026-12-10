<?php

declare(strict_types=1);

use Illuminate\Config\Repository as Config;
use Shieldon\Laravel\Support\Options;

it('reads a section of config/shieldon.php', function () {
    $options = Options::from(new Config(['shieldon' => ['panel' => ['path' => 'admin', 'days' => '7', 'on' => 'yes', 'ratio' => '0.5']]]), 'panel');

    expect($options->string('path', 'shieldon'))->toBe('admin')
        ->and($options->int('days', 1))->toBe(7)
        ->and($options->bool('on', false))->toBeTrue()
        ->and($options->float('ratio', 1.0))->toBe(0.5)
        ->and($options->nullableString('domain'))->toBeNull()
        ->and(Options::from(new Config, 'panel')->all())->toBe([]);
});

it('refuses a section that is not an array', function () {
    Options::from(new Config(['shieldon' => ['panel' => 'on']]), 'panel');
})->throws(InvalidArgumentException::class, 'shieldon.panel must be an array.');

it('refuses a value of the wrong type with its full key', function (string $method, array $arguments, string $message) {
    $options = new Options('shieldon.test', [
        'section' => 'not an array',
        'list' => ['a', 5],
        'flag' => 'maybe',
        'number' => 'many',
        'name' => 5,
    ]);

    expect(fn () => $options->{$method}(...$arguments))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'section' => ['section', ['section'], 'shieldon.test.section must be an array.'],
    'list with a number' => ['strings', ['list'], 'shieldon.test.list must be a list of strings.'],
    'bool' => ['bool', ['flag', false], 'shieldon.test.flag must be true or false.'],
    'float' => ['float', ['number', 1.0], 'shieldon.test.number must be a number.'],
    'nullable string' => ['nullableString', ['name'], 'shieldon.test.name must be a string or null.'],
]);
