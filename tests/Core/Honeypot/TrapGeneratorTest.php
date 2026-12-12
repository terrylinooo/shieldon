<?php

declare(strict_types=1);

use Random\Engine\Mt19937;
use Random\Randomizer;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Honeypot\TrapSet;

function seededGenerator(int $seed = 7): TrapGenerator
{
    return new TrapGenerator(new Randomizer(new Mt19937($seed)));
}

it('makes the number of traps asked, around the default keywords', function () {
    $traps = (new TrapGenerator)->generate(32, now: new DateTimeImmutable('2026-12-13T08:00:00Z'));
    $families = array_map(static fn (Trap $trap): string => $trap->family, $traps->traps);

    expect($traps->traps)->toHaveCount(32)
        ->and($traps->generatedAt->format(DATE_ATOM))->toBe('2026-12-13T08:00:00+00:00')
        // Spread evenly: every keyword twice.
        ->and(array_count_values($families))->toEqualCanonicalizing(array_fill_keys(TrapGenerator::KEYWORDS, 2));
});

it('makes paths that look real, each with a random id or token, in lower case', function () {
    $traps = seededGenerator()->generate(100);

    foreach ($traps->traps as $trap) {
        expect($trap->path)
            ->toMatch(Trap::PATH)
            ->toBe(strtolower($trap->path))
            ->toMatch('#/(?:[0-9a-f]{6,10}|\d{5,7})(?:/|\z)#')
            ->and($trap->name)->toMatch(Trap::NAME)->not->toMatch('/\d{3}|^(?:api|v\d|internal|rest)/');

        // A wallet's name shows in its paths.
        if (in_array($trap->family, ['apple-pay', 'paypal', 'google-pay'], true)) {
            expect($trap->path)->toContain('/'.$trap->family.'/');
        }
    }
});

it('names a trap after what it does', function () {
    $names = array_map(static fn (Trap $trap): string => $trap->name, seededGenerator()->generate(100, ['apple-pay'])->traps);

    expect(array_unique($names))->toEqualCanonicalizing(['paymentsApplePayValidateMerchant', 'checkoutApplePaySession', 'walletsApplePayMerchantSession']);
});

it('makes a different set each time', function () {
    $paths = static fn (TrapSet $traps): array => array_map(static fn (Trap $trap): string => $trap->path, $traps->traps);

    expect($paths((new TrapGenerator)->generate(16)))->not->toBe($paths((new TrapGenerator)->generate(16)))
        ->and($paths(seededGenerator(1)->generate(16)))->toBe($paths(seededGenerator(1)->generate(16)));
});

it('builds general traps around a keyword it has no templates for', function () {
    $traps = seededGenerator()->generate(20, ['crypto', 'paypal', 'crypto', '3ds']);

    expect(array_unique(array_map(static fn (Trap $trap): string => $trap->family, $traps->traps)))->toEqualCanonicalizing(['crypto', 'paypal', '3ds']);

    foreach ($traps->traps as $trap) {
        if ($trap->family === 'crypto') {
            expect($trap->path)->toContain('/crypto/')
                ->and($trap->name)->toStartWith('crypto');
        }

        if ($trap->family === '3ds') {
            expect($trap->name)->toStartWith('endpoint3ds');
        }
    }
});

it('never uses a path the app answers', function () {
    $refused = [];
    $traps = seededGenerator()->generate(30, ['paypal', 'order'], static function (string $path) use (&$refused): bool {
        // The app answers every PayPal checkout path.
        if (str_starts_with($path, '/checkout/paypal/')) {
            $refused[] = $path;

            return false;
        }

        return true;
    });

    expect($refused)->not->toBe([])
        ->and(array_filter($traps->traps, static fn (Trap $trap): bool => str_starts_with($trap->path, '/checkout/paypal/')))->toBe([])
        ->and($traps->traps)->toHaveCount(30);
});

it('gives up when every path is refused', function () {
    expect(fn () => seededGenerator()->generate(3, ['paypal'], static fn (): bool => false))
        ->toThrow(RuntimeException::class, 'Gave up after 151 paths');
});

it('refuses a count or a keyword out of bounds', function (int $count, array $keywords, string $message) {
    expect(fn () => (new TrapGenerator)->generate($count, $keywords))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'none' => [0, [], 'between 1 and 100 traps, 0 asked'],
    'too many' => [101, [], 'between 1 and 100 traps, 101 asked'],
    'upper case' => [3, ['PayPal'], '"PayPal" is not a keyword'],
    'a path' => [3, ['pay/pal'], '"pay/pal" is not a keyword'],
    'blank' => [3, [''], '"" is not a keyword'],
]);
