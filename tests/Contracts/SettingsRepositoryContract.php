<?php

declare(strict_types=1);

/**
 * The SettingsRepository contract, run against every implementation.
 *
 * The calling test sets $this->settings (the SettingsRepository).
 */
function settingsRepositoryContract(): void
{
    it('starts empty', function () {
        expect($this->settings->all())->toBe([])
            ->and($this->settings->get('missing'))->toBeNull()
            ->and($this->settings->get('missing', 'fallback'))->toBe('fallback');
    });

    it('reads every value back exactly as written', function () {
        $values = [
            'filters.frequency.per_minute' => 60,
            'ratio' => 1.0,
            'half' => 0.5,
            'enabled' => false,
            'nothing' => null,
            'name' => 'Shieldon 防火牆 "quoted" \\ /slashes/',
            'list' => ['192.0.2.1', '2001:db8::/32'],
            'map' => ['nested' => ['deep' => true, 'count' => 3], 'empty' => []],
        ];

        $this->settings->put($values);

        foreach ($values as $key => $value) {
            expect($this->settings->get($key, 'default'))->toBe($value);
        }

        ksort($values);

        expect($this->settings->all())->toBe($values);
    });

    it('tells a stored null from a missing key', function () {
        $this->settings->put(['nothing' => null]);

        expect($this->settings->get('nothing', 'default'))->toBeNull()
            ->and($this->settings->all())->toBe(['nothing' => null]);
    });

    it('overwrites and sorts keys by byte order', function () {
        $this->settings->put(['b' => 1, 'B' => 2, 'a.b' => 3, 'a_b' => 4]);
        $this->settings->put(['b' => 'changed']);

        expect($this->settings->all())->toBe(['B' => 2, 'a.b' => 3, 'a_b' => 4, 'b' => 'changed']);
    });

    it('forgets keys', function () {
        $this->settings->put(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->settings->forget('a', 'c', 'missing');
        $this->settings->forget();

        expect($this->settings->all())->toBe(['b' => 2]);
    });

    it('accepts an empty put', function () {
        $this->settings->put([]);

        expect($this->settings->all())->toBe([]);
    });

    it('rejects an invalid key', function (string $key) {
        $this->settings->get($key);
    })->throws(InvalidArgumentException::class)->with(['', '1abc', "abc\n", 'with space', 'semi;colon', str_repeat('k', 192)]);

    it('forgets nothing when one key is invalid', function () {
        $this->settings->put(['ok' => 1]);

        try {
            $this->settings->forget('ok', 'not ok');
            $this->fail('No exception thrown.');
        } catch (InvalidArgumentException) {
            expect($this->settings->all())->toBe(['ok' => 1]);
        }
    });

    it('writes nothing when one value is invalid', function (mixed $invalid) {
        try {
            $this->settings->put(['valid' => 1, 'invalid' => $invalid]);
            $this->fail('No exception thrown.');
        } catch (InvalidArgumentException) {
            expect($this->settings->all())->toBe([]);
        }
    })->with([
        'an object' => fn () => new stdClass,
        'infinity' => INF,
        'not a number' => NAN,
        'invalid UTF-8' => "\xC3\x28",
        'a nested object' => fn () => ['list' => [new stdClass]],
        'a resource' => fn () => STDOUT,
        'nested too deeply' => fn () => array_reduce(range(1, 33), fn (mixed $value): array => [$value], 'leaf'),
    ]);

    it('writes nothing when one key is invalid', function () {
        try {
            $this->settings->put(['valid' => 1, 'not valid' => 2]);
            $this->fail('No exception thrown.');
        } catch (InvalidArgumentException) {
            expect($this->settings->all())->toBe([]);
        }
    });
}
