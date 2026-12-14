<?php

declare(strict_types=1);

use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\SliderCaptcha;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Components\Glob;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Honeypot\InvalidTrapFile;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

test('Glob::matches returns false when a middle segment is missing', function (): void {
    expect(Glob::matches('a*b*c', 'aXc'))->toBeFalse()
        ->and(Glob::matches('a*b*c', 'axbxc'))->toBeTrue();
});

test('StageCost::rank orders costs from cheapest to dearest', function (): void {
    expect(StageCost::Memory->rank())->toBe(0)
        ->and(StageCost::Database->rank())->toBe(1)
        ->and(StageCost::Counters->rank())->toBe(2)
        ->and(StageCost::Dns->rank())->toBe(3);
});

test('TrapSet::fromJson rejects syntactically ISO-like but impossible calendar dates', function (): void {
    $json = json_encode([
        'version' => TrapSet::VERSION,
        'generated_at' => '2026-99-99T00:00:00+00:00',
        'traps' => [],
    ], JSON_THROW_ON_ERROR);

    expect(fn () => TrapSet::fromJson($json))
        ->toThrow(InvalidTrapFile::class, 'generated_at');
});

test('SliderCaptcha background disk cache reads valid entries, ignores corrupt entries and tolerates unwritable cache paths', function (): void {
    $root = sys_get_temp_dir().'/shieldon-slider-cache-'.bin2hex(random_bytes(4));
    mkdir($root, 0777, true);

    $makeBg = static function (string $path, int $w = 800, int $h = 400): void {
        $img = imagecreatetruecolor($w, $h);
        imagefilledrectangle($img, 0, 0, $w - 1, $h - 1, imagecolorallocate($img, 12, 110, 109));
        imagepng($img, $path);
    };

    $bg1 = $root.'/bg1.png';
    $bg2 = $root.'/bg2.png';
    $bg3 = $root.'/bg3.png';
    $bg4 = $root.'/bg4.png';
    $bg5 = $root.'/bg5.png';
    foreach ([$bg1, $bg2, $bg3, $bg4, $bg5] as $bg) {
        $makeBg($bg);
    }

    $cacheDir = $root.'/cache';
    $secret = str_repeat('s', 32);
    $clock = new FrozenClock(1_767_225_600);
    $counters = new InMemoryCounterStore($clock);
    $visitor = new Visitor('192.0.2.1');
    $options = new FormOptions('en');

    try {
        // 1. First render scales 800x400 -> 640x320 and writes cache file in $cacheDir.
        $first = new SliderCaptcha(
            secret: $secret,
            counters: $counters,
            clock: $clock,
            backgrounds: [$bg1],
            cacheDirectory: $cacheDir,
        );
        expect($first->form($visitor, $options))->toContain('data:image/');

        $written = glob($cacheDir.'/*.png') ?: [];
        expect($written)->toHaveCount(1);

        // 2. Pre-seed a valid cached PNG for $bg2 so background() misses static $pictures and reads from disk.
        $stamp2 = implode('|', [realpath($bg2), filemtime($bg2), filesize($bg2), 320, 160]);
        $family2 = 'shieldon-slider-'.substr(hash_hmac('sha256', (string) realpath($bg2), $secret), 0, 24).'-';
        $cache2 = $cacheDir.'/'.$family2.substr(hash_hmac('sha256', $stamp2, $secret), 0, 16).'.png';
        copy($written[0], $cache2);

        $hit = new SliderCaptcha(
            secret: $secret,
            counters: $counters,
            clock: $clock,
            backgrounds: [$bg2],
            cacheDirectory: $cacheDir,
        );
        expect($hit->form($visitor, $options))->toContain('data:image/');

        // 3. Pre-seed a corrupt cached file for $bg3 so cached() rejects it and falls back to decoding.
        $stamp3 = implode('|', [realpath($bg3), filemtime($bg3), filesize($bg3), 320, 160]);
        $family3 = 'shieldon-slider-'.substr(hash_hmac('sha256', (string) realpath($bg3), $secret), 0, 24).'-';
        $cache3 = $cacheDir.'/'.$family3.substr(hash_hmac('sha256', $stamp3, $secret), 0, 16).'.png';
        file_put_contents($cache3, 'not-a-png');

        $corrupt = new SliderCaptcha(
            secret: $secret,
            counters: $counters,
            clock: $clock,
            backgrounds: [$bg3],
            cacheDirectory: $cacheDir,
        );
        expect($corrupt->form($visitor, $options))->toContain('data:image/');

        // 4. Uncreatable cache directory (parent is a regular file) -> keep() returns early.
        $blocker = $root.'/blocker';
        file_put_contents($blocker, 'x');
        $blocked = new SliderCaptcha(
            secret: $secret,
            counters: $counters,
            clock: $clock,
            backgrounds: [$bg4],
            cacheDirectory: $blocker.'/nested',
        );
        expect($blocked->form($visitor, $options))->toContain('data:image/');

        // 5. Existing directory at the exact cache file path -> rename() fails even as root, keep() returns early.
        $roDir = $root.'/readonly';
        mkdir($roDir, 0777, true);
        $stamp5 = implode('|', [realpath($bg5), filemtime($bg5), filesize($bg5), 320, 160]);
        $family5 = 'shieldon-slider-'.substr(hash_hmac('sha256', (string) realpath($bg5), $secret), 0, 24).'-';
        $cache5 = $roDir.'/'.$family5.substr(hash_hmac('sha256', $stamp5, $secret), 0, 16).'.png';
        mkdir($cache5, 0777, true);
        $readonly = new SliderCaptcha(
            secret: $secret,
            counters: $counters,
            clock: $clock,
            backgrounds: [$bg5],
            cacheDirectory: $roDir,
        );
        expect($readonly->form($visitor, $options))->toContain('data:image/');
    } finally {
        $cleanup = static function (string $dir) use (&$cleanup): void {
            if (! is_dir($dir)) {
                return;
            }
            @chmod($dir, 0777);
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir.'/'.$entry;
                is_dir($path) ? $cleanup($path) : @unlink($path);
            }
            @rmdir($dir);
        };
        $cleanup($root);
    }
});
