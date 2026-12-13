<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\InvalidProbePattern;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\StaticAppRoutes;

it('says which path of the app\'s list takes a visitor\'s path, compared as the probes are', function () {
    $routes = new StaticAppRoutes(['/info.php', '/admin/', '**/status.json']);

    expect($routes->answering(new Visitor('192.0.2.1', path: '/%69nfo.PHP')))->toBe('/info.php')
        ->and($routes->answering(new Visitor('192.0.2.1', path: '/admin/backups')))->toBe('/admin/')
        ->and($routes->answering(new Visitor('192.0.2.1', path: '/api/status.json')))->toBe('**/status.json')
        ->and($routes->answering(new Visitor('192.0.2.1', path: '/.env')))->toBeNull();
});

it('lets the app\'s paths through the probes stage', function () {
    $stage = new ProbeRule(new ProbeCatalogue(DefaultCatalogue::groups()), routes: new StaticAppRoutes(['/info.php']));

    expect($stage->inspect(new Visitor('192.0.2.1', path: '/info.php')))->toBeNull()
        ->and($stage->inspect(new Visitor('192.0.2.1', path: '/phpinfo.php')))->not->toBeNull();
});

it('refuses a path that is not a pattern', function () {
    expect(fn () => new StaticAppRoutes(['info.php']))->toThrow(InvalidProbePattern::class, 'must start with');
});
