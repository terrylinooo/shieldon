<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Clock\SystemClock;

it('stands still until moved', function () {
    $clock = new FrozenClock(1_000);

    expect($clock->now()->getTimestamp())->toBe(1_000);

    $clock->advance(61);
    expect($clock->now()->getTimestamp())->toBe(1_061);

    $clock->advance(-1);
    expect($clock->now()->getTimestamp())->toBe(1_060);

    $clock->set(new DateTimeImmutable('@5000'));
    expect($clock->now()->getTimestamp())->toBe(5_000);

    $clock->set(42);
    expect($clock->now()->getTimestamp())->toBe(42);
});

it('reads the system time', function () {
    expect((new SystemClock)->now()->getTimestamp())->toBeGreaterThanOrEqual(time() - 1)->toBeLessThanOrEqual(time() + 1);
});
