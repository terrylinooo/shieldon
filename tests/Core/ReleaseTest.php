<?php

declare(strict_types=1);

use Shieldon\Core\Firewall;

it('names the release the changelog lists last', function () {
    $changelog = (string) file_get_contents(__DIR__.'/../../CHANGELOG.md');

    expect(preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $match))->toBe(1)
        ->and($match[1])->toBe(Firewall::VERSION);
});

it('suggests packages for classes that exist', function () {
    /** @var array{suggest: array<string, string>} $composer */
    $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    // A class has at least three segments; "Shieldon\Core" alone is the namespace.
    preg_match_all('/Shieldon(?:\\\\[A-Za-z0-9]+){2,}/', implode("\n", $composer['suggest']), $matches);

    expect($matches[0])->not->toBeEmpty();

    foreach ($matches[0] as $class) {
        expect(class_exists($class))->toBeTrue($class);
    }
});
