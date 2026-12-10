<?php

declare(strict_types=1);

use Shieldon\Core\Firewall;

it('names the release the changelog lists last', function () {
    $changelog = (string) file_get_contents(__DIR__.'/../../CHANGELOG.md');

    expect(preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $match))->toBe(1)
        ->and($match[1])->toBe(Firewall::VERSION);
});
