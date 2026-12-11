<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\Truncate;

it('truncates to a number of characters, not bytes', function () {
    expect(Truncate::to('short', 10))->toBe('short')
        ->and(Truncate::to(str_repeat('封', 10), 10))->toBe(str_repeat('封', 10))
        ->and(Truncate::to(str_repeat('封', 11), 10))->toBe(str_repeat('封', 9).'…')
        ->and(Truncate::to(str_repeat('a', 11), 10))->toBe(str_repeat('a', 9).'…');
});

it('counts characters outside the BMP twice in UTF-16 mode', function () {
    expect(Truncate::to(str_repeat('🔥', 10), 10))->toBe(str_repeat('🔥', 10))
        ->and(Truncate::to(str_repeat('🔥', 5), 10, utf16: true))->toBe(str_repeat('🔥', 5))
        ->and(Truncate::to(str_repeat('🔥', 6), 10, utf16: true))->toBe(str_repeat('🔥', 4).'…')
        ->and(Truncate::to('a'.str_repeat('🔥', 5), 10, utf16: true))->toBe('a'.str_repeat('🔥', 4).'…');
});

it('truncates text that is not UTF-8 by bytes', function () {
    expect(Truncate::to(str_repeat("\xFF", 11), 10))->toBe(str_repeat("\xFF", 7).'...')
        ->and(Truncate::to(str_repeat("\xFF", 10), 10))->toBe(str_repeat("\xFF", 10))
        ->and(Truncate::to(str_repeat("\xFF", 5), 2))->toBe('...');
});
