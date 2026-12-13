<?php

declare(strict_types=1);

use Shieldon\Core\Probes\InvalidProbePattern;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\ProbePattern;

/**
 * @return list<string>
 */
function probeSegments(string $path): array
{
    return ProbeCatalogue::segments($path) ?? [];
}

it('reads a pattern from the root, at any depth, as a directory, in lower case', function () {
    $exact = ProbePattern::parse('/WP-Login.php');
    $anywhere = ProbePattern::parse('**/.env');
    $directory = ProbePattern::parse('/wp-admin/');

    expect($exact)
        ->pattern->toBe('/wp-login.php')
        ->anywhere->toBeFalse()
        ->directory->toBeFalse()
        ->segments->toBe(['wp-login.php'])
        ->literal->toBe('wp-login.php')
        ->and($anywhere)->anywhere->toBeTrue()->segments->toBe(['.env'])
        ->and($directory)->directory->toBeTrue()->segments->toBe(['wp-admin'])
        ->and(ProbePattern::parse('**/*/vendor/phpunit/')->literal)->toBe('vendor')
        ->and(ProbePattern::parse('/*.sql')->literal)->toBeNull();
});

it('matches the path it names, and no other', function (string $pattern, array $yes, array $no) {
    $parsed = ProbePattern::parse($pattern);

    foreach ($yes as $path) {
        expect($parsed->matches(probeSegments($path)))->toBeTrue("{$pattern} should match {$path}");
    }

    foreach ($no as $path) {
        expect($parsed->matches(probeSegments($path)))->toBeFalse("{$pattern} should not match {$path}");
    }
})->with([
    'exact, from the root' => ['/wp-login.php', ['/wp-login.php', '/WP-LOGIN.PHP'], ['/blog/wp-login.php', '/wp-login.php/x', '/wp-login.phps', '/']],
    'at any depth' => ['**/.env', ['/.env', '/api/.env', '/a/b/c/.env'], ['/.env/x', '/.envy', '/x.env', '/.environment']],
    'a directory' => ['/wp-admin/', ['/wp-admin', '/wp-admin/', '/wp-admin/install.php'], ['/blog/wp-admin', '/wp-administrator']],
    'a directory at any depth' => ['**/.git/', ['/.git', '/.git/config', '/app/.git/HEAD'], ['/.gitignore', '/git/config']],
    'a star in a segment' => ['/*.sql', ['/dump.sql', '/.sql'], ['/db/dump.sql', '/dump.sql.gz', '/dump.sqlite']],
    'a star at any depth' => ['**/phpmyadmin*/', ['/phpmyadmin', '/phpMyAdmin-5.2.1/index.php', '/tools/phpmyadmin2/'], ['/my-phpmyadmin', '/php/myadmin']],
    'several segments at any depth' => ['**/vendor/phpunit/', ['/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php', '/laravel/vendor/phpunit'], ['/vendor/phpunitx', '/phpunit/vendor']],
    'several segments, a file' => ['**/sites/default/settings.php', ['/sites/default/settings.php', '/drupal/sites/default/settings.php'], ['/sites/default/settings.php/x', '/default/settings.php']],
]);

it('refuses a pattern that does not fit', function (string $pattern, string $message) {
    expect(fn () => ProbePattern::parse($pattern))->toThrow(InvalidProbePattern::class, $message);
})->with([
    'no leading slash' => ['.env', 'must start with "/" or "**/"'],
    'empty' => ['', 'must start with'],
    'the root alone' => ['/', 'must start with'],
    'a space' => ['/wp admin', 'must start with'],
    'a percent sign' => ['/%2eenv', 'must start with'],
    'a query' => ['/index.php?x', 'must start with'],
    'an empty segment' => ['/a//b', 'must start with'],
    'too long' => ['/'.str_repeat('a', 200), 'at most 200 characters'],
    'a dot segment' => ['/a/./b', 'may not hold a "." or ".." segment'],
    'a dot-dot segment' => ['**/../etc', 'may not hold a "." or ".." segment'],
    'stars inside' => ['/a/**/b', 'nor "**" but at its start'],
    'every path' => ['/*', 'at least 3 characters besides'],
    'almost every path' => ['**/*.a/', 'at least 3 characters besides'],
    'too many stars' => ['/a*b*c*d*e*f*g*h*i*j', 'at most 8 stars'],
    // Paths are compared without trailing dots: it would never match.
    'a trailing dot' => ['/files/report.', 'may not end a segment with a dot'],
    'dots alone' => ['/files/.../x', 'may not end a segment with a dot'],
    'a star and a dot' => ['**/backup*.', 'may not end a segment with a dot'],
]);

it('quotes a pattern it refuses without its control characters, cut short', function () {
    expect(fn () => ProbePattern::parse("/a\nb"))->toThrow(InvalidProbePattern::class, 'Probe pattern "/a?b"')
        ->and(fn () => ProbePattern::parse(str_repeat(' x', 60)))->toThrow(InvalidProbePattern::class, '..." must start');
});
