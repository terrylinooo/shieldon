<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as FoundationHttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Honeypot\TrapRoutes;
use Shieldon\Laravel\Http\Middleware\CatchProbes;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Inspection\StageFactory;
use Shieldon\Laravel\Probes\RouterPaths;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\ShieldonServiceProvider;
use Shieldon\Tests\Laravel\Fixtures\AllowWithoutReason;
use Shieldon\Tests\Laravel\Fixtures\CountingStage;

/** A visitor from the internet; an internal address is never banned. */
const PROBE_CLIENT = '203.0.113.60';

/** The routes as written, and as route:cache serves them (CompiledRouteCollection). */
const ROUTE_COLLECTIONS = ['live routes' => [false], 'cached routes' => [true]];

function freshProbes(): void
{
    foreach ([Settings::class, PipelineLayout::class, InspectionPipeline::class, Firewall::class, ProbeCatalogue::class, ProbeRule::class, AppRoutes::class] as $class) {
        app()->forgetInstance($class);
    }
}

/**
 * The routes defined so far, cached as route:cache would when $cached.
 */
function probeRoutes(bool $cached): void
{
    $router = app('router');
    $router->getRoutes()->refreshNameLookups();

    if ($cached) {
        $router->setCompiledRoutes($router->getRoutes()->compile());
    }

    app()->forgetInstance(AppRoutes::class);
}

function probesSignIn(object $test, ?Permissions $permissions = null): void
{
    app(Accounts::class)->create('ops', '', 'correct horse battery', $permissions === null ? Role::Owner : Role::Viewer, $permissions);
    $test->postJson('/shieldon/api/auth/login', ['username' => 'ops', 'password' => 'correct horse battery'])->assertOk();
}

beforeEach(function () {
    // Frozen, so a ban's Retry-After is its whole length however long
    // the requests before it took.
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('shieldon.pages.show_reason', true);
    config()->set('cache.default', 'array');
    config()->set('hashing.bcrypt.rounds', 4);
    Route::middleware('shieldon')->get('/page', fn () => 'page');
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('a probe no route serves', function () {
    beforeEach(function () {
        $this->withServerVariables(['REMOTE_ADDR' => PROBE_CLIENT]);
    });

    it('reaches the firewall through the global middleware and the router\'s event the provider adds', function () {
        expect(app(Kernel::class)->getGlobalMiddleware())->toContain(CatchProbes::class)
            ->and(Event::hasListeners(RouteMatched::class))->toBeTrue();
    });

    it('is denied, and the address banned for a day at the third probe within 10 minutes', function () {
        Event::fake([IpBanned::class]);

        $this->getJson('/.env')->assertForbidden()->assertJson(['action' => 'deny', 'reason' => 'scan_probe']);
        $this->postJson('/wp-login.php')->assertForbidden();

        expect(app(RuleRepository::class)->find(PROBE_CLIENT))->toBeNull();

        $this->getJson('/phpmyadmin/index.php')->assertForbidden()->assertHeader('Retry-After', '86400');
        $rule = app(RuleRepository::class)->find(PROBE_CLIENT);

        expect($rule?->reason)->toBe(Reason::ScanProbe)
            ->and($rule?->secondsLeft(Carbon::now()->toDateTimeImmutable()))->toBe(86400);

        Event::assertDispatched(IpBanned::class, static fn (IpBanned $event): bool => ! $event->manual && $event->rule->reason === Reason::ScanProbe);

        // Every page from then on, as the stored ban says.
        freshProbes();
        $this->getJson('/page')->assertForbidden()->assertJson(['reason' => 'scan_probe']);
    });

    it('is caught in every spelling', function (string $uri) {
        $this->getJson($uri)->assertForbidden()->assertJson(['reason' => 'scan_probe']);
    })->with(['/%2eenv', '/.ENV', '//.env', '/x/../.env', '/.env.', '/laravel/core/.env?x=1', '/.git/config']);

    it('is a plain 404 when it is no probe', function (string $uri) {
        $this->get($uri)->assertNotFound();
    })->with(['/missing', '/blog/how-to-use-dotenv', '/wp-content/uploads/2019/05/photo.jpg', '/robots.txt', '/settings/backups']);

    it('is answered before a catch-all or fallback route runs', function (string $kind, bool $cached) {
        $ran = 0;
        $action = function () use (&$ran): string {
            $ran++;

            return 'page of the catch-all';
        };
        $kind === 'fallback' ? Route::fallback($action) : Route::get('/{any}', $action)->where('any', '.*');
        probeRoutes($cached);

        $this->getJson('/.env')->assertForbidden()->assertJson(['reason' => 'scan_probe']);

        expect($ran)->toBe(0);

        $this->get('/missing')->assertSuccessful()->assertSee('page of the catch-all');

        expect($ran)->toBe(1);
    })->with(['a fallback route' => ['fallback'], 'a catch-all route' => ['catch-all']])->with(ROUTE_COLLECTIONS);

    it('is let through where a route of parameters only serves the path, and caught where it answers 404', function (bool $cached) {
        Route::get('/{user}/{repo}', fn (string $user, string $repo) => "repository {$user}/{$repo}")->where(['user' => '[a-z0-9-]+', 'repo' => '[a-z0-9.-]+']);
        Route::get('/{slug}', fn (string $slug) => $slug === 'backup' ? 'our page on backups' : abort(404));
        probeRoutes($cached);

        // A single-page app's script asking its API: never banned, never denied.
        foreach (range(1, 4) as $ignored) {
            $this->withHeaders(['Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors'])
                ->getJson('/alice/wp-admin')
                ->assertOk();
        }

        $this->get('/backup')->assertOk()->assertSee('our page on backups');
        $this->getJson('/backups')->assertForbidden()->assertJson(['reason' => 'scan_probe']);

        expect(app(RuleRepository::class)->count())->toBe(0);
    })->with(ROUTE_COLLECTIONS);

    it('is caught where a lookup route behind the firewall answers 404, by the probes stage alone', function (string $where, bool $cached) {
        $count = new CountingStage;
        app()->instance($count::class, $count);
        config()->set('shieldon.stages', [$count::class, ProbeRule::class]);
        freshProbes();
        $route = Route::get('/{slug}', fn (string $slug) => $slug === 'backup' ? 'our page on backups' : abort(404));
        $where === 'global' ? app(Kernel::class)->prependMiddleware(FirewallMiddleware::class) : $route->middleware('shieldon');
        probeRoutes($cached);

        $this->get('/backup')->assertOk()->assertSee('our page on backups');
        $this->getJson('/xmlrpc.php')->assertForbidden()->assertJson(['reason' => 'scan_probe']);
        $this->getJson('/wp-login.php')->assertForbidden();
        $this->get('/missing-page')->assertNotFound();

        // Each request seen once by the other stages, the probes' second look included.
        expect($count->seen)->toBe(4)
            ->and(app(RuleRepository::class)->find(PROBE_CLIENT))->toBeNull();

        $this->getJson('/.env')->assertForbidden()->assertHeader('Retry-After', '86400');

        expect(app(RuleRepository::class)->find(PROBE_CLIENT)?->reason)->toBe(Reason::ScanProbe);
    })->with(['on the route' => ['route'], 'global' => ['global']])->with(ROUTE_COLLECTIONS);

    it('takes no second look at a request a stage allowed, with a reason or without', function (Closure $allow, array $headers) {
        $allow();
        freshProbes();
        Route::middleware('shieldon')->get('/{slug}', fn () => abort(404));
        probeRoutes(false);

        foreach (range(1, 4) as $ignored) {
            $this->withHeaders($headers)->get('/.env')->assertNotFound();
        }

        expect(app(RuleRepository::class)->count())->toBe(0);
    })->with([
        'the allow list' => [fn () => config()->set('shieldon.rules.ip.allow', [PROBE_CLIENT]), []],
        'an app\'s stage allowing its monitoring' => [fn () => config()->set('shieldon.stages', [AllowWithoutReason::class, ProbeRule::class]), ['User-Agent' => 'monitor']],
    ]);

    it('lets a file a prefixed lookup route serves through, and catches one it has not', function (bool $cached) {
        Route::get('/storage/{path}', fn (string $path) => $path === 'exports/data.sql' ? 'the export' : abort(404))->where('path', '.*');
        probeRoutes($cached);

        // As curl downloads it: no Sec-Fetch header, so a probe would count towards a ban.
        foreach (range(1, 4) as $ignored) {
            $this->get('/storage/exports/data.sql')->assertOk()->assertSee('the export');
        }

        expect(app(RuleRepository::class)->count())->toBe(0);

        $this->getJson('/storage/old/dump.sql')->assertForbidden()->assertJson(['reason' => 'scan_probe']);
    })->with(ROUTE_COLLECTIONS);

    it('is let through when a route of the app answers it, with or without the middleware', function (bool $guarded, bool $cached) {
        $route = Route::get('/info.php', fn () => 'our info');
        $guarded && $route->middleware('shieldon');
        probeRoutes($cached);

        $this->get('/info.php')->assertOk()->assertSee('our info');

        expect(app(RuleRepository::class)->count())->toBe(0);
    })->with(['unguarded' => [false], 'behind the shieldon middleware' => [true]])->with(ROUTE_COLLECTIONS);

    it('leaves the route of the request its bound parameters when it asks the routes', function (bool $cached) {
        app(SettingsRepository::class)->put(['probes.patterns' => ['**/backups/']]);
        freshProbes();
        Route::bind('backup', fn (string $value): stdClass => (object) ['id' => (int) $value]);
        Route::middleware([SubstituteBindings::class, FirewallMiddleware::class])
            ->get('/admin/backups/{backup}', fn (stdClass $backup): string => 'backup '.$backup->id);
        probeRoutes($cached);

        $this->get('/admin/backups/5')->assertOk()->assertSee('backup 5');
    })->with(ROUTE_COLLECTIONS);

    it('takes a path beginning with "//" for a path, not a host', function (string $uri) {
        Route::get('/login', fn () => 'sign in');
        probeRoutes(false);

        $this->getJson($uri)->assertForbidden()->assertJson(['reason' => 'scan_probe']);
        $this->get('/login')->assertOk();
    })->with(['//wp-admin/login', '//phpmyadmin/login']);

    it('asks the routes with the scheme and host the app sees', function () {
        Route::get('/info.php', ['https', fn () => 'secure info']);
        Route::domain('shop.test')->get('/phpinfo.php', fn () => 'shop info');
        probeRoutes(false);

        $this->get('https://localhost/info.php')->assertOk()->assertSee('secure info');
        $this->get('http://shop.test/phpinfo.php')->assertOk()->assertSee('shop info');
        $this->getJson('http://localhost/phpinfo.php')->assertForbidden();
        $this->getJson('http://localhost/info.php')->assertForbidden();

        // Behind a trusted proxy, the host it forwards.
        TrustProxies::at('127.0.0.1');

        try {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->withHeaders(['X-Forwarded-Host' => 'shop.test', 'X-Forwarded-For' => PROBE_CLIENT])
                ->get('http://localhost/phpinfo.php')
                ->assertOk()
                ->assertSee('shop info');
        } finally {
            TrustProxies::flushState();
        }
    });

    it('costs a request a route answers nothing, the homepage included', function () {
        Route::get('/', fn () => 'home');
        Route::get('/missing-model', fn () => abort(404));
        probeRoutes(false);
        freshProbes();
        app()->bind(ProbeCatalogue::class, fn () => throw new RuntimeException('The catalogue was read.'));
        app()->bind(PipelineLayout::class, fn () => throw new RuntimeException('The settings were read.'));

        $this->get('/')->assertOk()->assertSee('home');
        $this->get('/missing-model')->assertNotFound();
    });

    it('is left alone when a route answers it for other methods', function () {
        Route::post('/xmlrpc.php', fn () => 'rpc');

        $this->get('/xmlrpc.php')->assertStatus(405);
    });

    it('is inspected once where the middleware also runs on every request', function () {
        $count = new CountingStage;
        app()->instance($count::class, $count);
        config()->set('shieldon.stages', [$count::class, ProbeRule::class]);
        freshProbes();
        app(Kernel::class)->prependMiddleware(FirewallMiddleware::class);

        $this->getJson('/.env')->assertForbidden();

        expect($count->seen)->toBe(1);
    });

    it('is a 404 while the stage is switched off, or the firewall is', function (Closure $off) {
        $off();
        freshProbes();

        $this->get('/.env')->assertNotFound();
    })->with([
        'the stage' => fn () => app(SettingsRepository::class)->put(['pipeline.disabled' => ['probes']]),
        'the firewall' => fn () => config()->set('shieldon.enabled', false),
    ]);

    it('takes the administrator\'s own patterns and exceptions, without the groups switched off', function () {
        app(SettingsRepository::class)->put([
            'probes.disabled_groups' => ['wordpress'],
            'probes.patterns' => ['/old-admin/'],
            'probes.exceptions' => ['/.env.example'],
        ]);
        freshProbes();

        $this->getJson('/old-admin/users')->assertForbidden()->assertJson(['reason' => 'scan_probe']);
        $this->get('/.env.example')->assertNotFound();
        $this->get('/wp-login.php')->assertNotFound();
        $this->getJson('/random.php')->assertNotFound();
    });

    it('takes the groups and patterns the configuration adds', function () {
        config()->set('shieldon.probes.extra', ['legacy' => ['/old-cms/'], 'dotfiles' => ['/secret.txt']]);
        freshProbes();

        expect(app(ProbeCatalogue::class)->find('/old-cms/x')?->group)->toBe('legacy')
            ->and(app(ProbeCatalogue::class)->find('/secret.txt')?->group)->toBe('dotfiles');

        // A catalogue of its own replaces Shieldon's.
        config()->set('shieldon.probes.catalogue', ['mine' => ['/only-this']]);
        freshProbes();

        expect(app(ProbeCatalogue::class)->isProbe('/.env'))->toBeFalse()
            ->and(app(ProbeCatalogue::class)->isProbe('/only-this'))->toBeTrue();
    });

    it('switches php_files off where the configuration lacks the switches', function () {
        config()->set('shieldon.probes', array_diff_key(config('shieldon.probes'), array_flip(['catalogue', 'disabled_groups'])));
        freshProbes();

        expect(app(ProbeCatalogue::class)->isProbe('/.env'))->toBeTrue()
            ->and(app(ProbeCatalogue::class)->isProbe('/random.php'))->toBeFalse();
    });

    it('denies, but bans nobody, for what a browser fetched for another site, unless set to', function (bool $toggle, bool $banned) {
        app(SettingsRepository::class)->put(['probes.ban_cross_site' => $toggle, 'probes.ban_after' => 1]);
        freshProbes();

        $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'image', 'Sec-Fetch-Mode' => 'no-cors'])
            ->get('/.env')
            ->assertForbidden();

        expect(app(RuleRepository::class)->find(PROBE_CLIENT) !== null)->toBe($banned);
    })->with(['off' => [false, false], 'on' => [true, true]]);

    it('denies, but never bans, an internal address', function () {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7']);

        foreach (range(1, 4) as $ignored) {
            $this->get('/.env')->assertForbidden();
        }

        expect(app(RuleRepository::class)->count())->toBe(0);
    });
});

it('adds the global middleware only while shieldon.probes.catch_unrouted is on', function (bool $on) {
    config()->set('shieldon.probes.catch_unrouted', $on);
    $kernel = new FoundationHttpKernel(app(), app('router'));
    app()->instance(Kernel::class, $kernel);

    (fn () => $this->catchUnroutedProbes())->call(new ShieldonServiceProvider(app()));

    expect(in_array(CatchProbes::class, $kernel->getGlobalMiddleware(), true))->toBe($on);
})->with(['on' => [true], 'off' => [false]]);

describe('the app\'s routes', function () {
    it('say which route answers a path', function (bool $cached) {
        Route::get('/info.php', fn () => 'info')->name('info');
        Route::get('/status', fn () => 'status');
        Route::post('/xmlrpc.php', fn () => 'rpc');
        Route::get('/files/{name}', fn () => 'file');
        Route::get('/{user}/{repo}', fn () => 'repo');
        probeRoutes($cached);
        $routes = new RouterPaths(app('router'));

        expect($routes->answering(new Visitor('192.0.2.1', path: '/info.php')))->toBe('info')
            ->and($routes->answering(new Visitor('192.0.2.1', path: '/status')))->toBe('/status')
            ->and($routes->answering(new Visitor('192.0.2.1', path: '/files/.env')))->toBe('/files/{name}')
            ->and($routes->answering(new Visitor('192.0.2.1', path: '/alice/backups')))->toBe('/{user}/{repo}')
            ->and($routes->answering(new Visitor('192.0.2.1', path: '/xmlrpc.php')))->toBe('a route of /xmlrpc.php for other methods')
            ->and($routes->answering(new Visitor('192.0.2.1', method: 'POST', path: '/xmlrpc.php')))->toBe('/xmlrpc.php')
            ->and($routes->answering(new Visitor('192.0.2.1', path: '/.env')))->toBeNull()
            // Asked again, from memory.
            ->and($routes->answering(new Visitor('192.0.2.1', path: '/.env')))->toBeNull()
            ->and($routes->routeOf(new Visitor('192.0.2.1', path: '/status'))?->uri())->toBe('status')
            ->and($routes->routeOf(new Visitor('192.0.2.1', path: '/xmlrpc.php')))->toBeNull()
            ->and($routes->routeOf(new Visitor('192.0.2.1', path: '/x', host: 'bad host')))->toBeNull();
    })->with(ROUTE_COLLECTIONS);

    it('count no fallback, catch-all or trap route as answering', function (string $kind, bool $cached) {
        match ($kind) {
            'fallback' => Route::fallback(fn () => 'fallback'),
            'catch-all' => Route::get('/{any}', fn () => 'any')->where('any', '.*'),
            'trap' => Route::get('/.env', fn () => 'trap')->defaults(TrapRoutes::MARK, true),
        };
        probeRoutes($cached);
        $routes = new RouterPaths(app('router'));

        expect($routes->answering(new Visitor('192.0.2.1', path: '/.env')))->toBeNull()
            ->and($routes->routeOf(new Visitor('192.0.2.1', path: '/.env')))->not->toBeNull();
    })->with(['a fallback route' => ['fallback'], 'a catch-all route' => ['catch-all'], 'a trap route' => ['trap']])->with(ROUTE_COLLECTIONS);

    it('tell the kinds of route apart', function (Closure $route, string $kind) {
        expect(RouterPaths::kindOf($route()))->toBe($kind);
    })->with([
        'the root' => [fn () => Route::get('/', fn () => 'home'), RouterPaths::ROUTE],
        'a fixed segment' => [fn () => Route::get('/files/{name}', fn () => 'file'), RouterPaths::ROUTE],
        'a fixed segment and a catch-all' => [fn () => Route::get('/docs/{path}', fn () => 'doc')->where('path', '.*'), RouterPaths::LOOKUP],
        'the local disk' => [fn () => Route::get('/storage/{path}', fn () => 'file')->where('path', '.*'), RouterPaths::LOOKUP],
        'a parameter taking "/" in a suffix' => [fn () => Route::get('/{page}', fn () => 'page')->where('page', '.+\.html'), RouterPaths::CATCH_ALL],
        'a parameter taking "/" in a class' => [fn () => Route::get('/{page}', fn () => 'page')->where('page', '[\w/.-]+'), RouterPaths::CATCH_ALL],
        'a parameter excluding "/"' => [fn () => Route::get('/{page}', fn () => 'page')->where('page', '[^/]+'), RouterPaths::LOOKUP],
        'a fixed segment and a parameter within one' => [fn () => Route::get('/posts/{year}', fn () => 'posts')->where('year', '\d{4}'), RouterPaths::ROUTE],
        'parameters only' => [fn () => Route::get('/{user}/{repo}', fn () => 'repo'), RouterPaths::LOOKUP],
        'parameters with a pattern' => [fn () => Route::get('/{slug}', fn () => 'page')->where('slug', '[a-z0-9-]+'), RouterPaths::LOOKUP],
        'a parameter taking "/"' => [fn () => Route::get('/{any}', fn () => 'any')->where('any', '.*'), RouterPaths::CATCH_ALL],
        'a pattern that does not compile' => [fn () => Route::get('/{any}', fn () => 'any')->where('any', '('), RouterPaths::LOOKUP],
        'a fallback' => [fn () => Route::fallback(fn () => 'fallback'), RouterPaths::CATCH_ALL],
    ]);

    it('take a route of parameters for not serving the path while told so', function () {
        Route::get('/{slug}', fn () => 'page');
        probeRoutes(false);
        $routes = new RouterPaths(app('router'));
        $visitor = new Visitor('192.0.2.1', path: '/backup', host: 'localhost', scheme: 'http');

        expect($routes->unserved(Request::create('http://localhost/backup'), fn () => $routes->answering($visitor)))->toBeNull()
            ->and($routes->answering($visitor))->toBe('/{slug}');
    });

    it('leave the parameters of the route in flight as they are', function (bool $cached) {
        Route::get('/admin/backups/{backup}', fn () => 'backup');
        probeRoutes($cached);
        $request = Request::create('/admin/backups/5');
        $route = app('router')->getRoutes()->match($request);
        $route->setParameter('backup', $model = (object) ['id' => 5]);

        (new RouterPaths(app('router')))->answering(new Visitor('192.0.2.1', path: '/admin/backups/7'));

        expect($route->parameter('backup'))->toBe($model);
    })->with(ROUTE_COLLECTIONS);

    it('forget what they said once they said it of many paths', function () {
        $routes = new RouterPaths(app('router'));

        foreach (range(0, RouterPaths::MEMORY) as $n) {
            $routes->answering(new Visitor('192.0.2.1', path: '/p'.$n));
        }

        $memory = (fn (): array => $this->memory)->call($routes);

        expect($memory)->toHaveCount(1);
    });

    it('tell a route\'s kind once for as long as the route lives', function () {
        $route = Route::get('/{slug}', fn () => 'page');

        expect(RouterPaths::kindOf($route))->toBe(RouterPaths::LOOKUP);

        // Told before: a change to the route afterwards is not read again.
        $route->where('slug', '.*');

        expect(RouterPaths::kindOf($route))->toBe(RouterPaths::LOOKUP)
            ->and(RouterPaths::kindOf(Route::get('/{any}', fn () => 'any')->where('any', '.*')))->toBe(RouterPaths::CATCH_ALL);
    });
});

describe('the Rule components page', function () {
    it('lists the catalogue\'s groups, which are on, and the administrator\'s patterns', function () {
        app(SettingsRepository::class)->put(['probes.disabled_groups' => ['wordpress', 'gone'], 'probes.patterns' => ['/old-admin/'], 'probes.exceptions' => ['/.env.example']]);
        probesSignIn($this);

        $response = $this->getJson('/shieldon/api/components/probes')->assertOk();
        $groups = collect($response->json('groups'))->keyBy('name');

        expect($response->json('enabled'))->toBeTrue()
            ->and($groups->keys()->all())->toBe(array_keys(DefaultCatalogue::GROUPS))
            ->and($groups['dotfiles']['enabled'])->toBeTrue()
            ->and($groups['dotfiles']['patterns'])->toContain('**/.env')
            ->and($groups['wordpress']['enabled'])->toBeFalse()
            ->and($groups['php_files']['enabled'])->toBeFalse()
            ->and($response->json('custom'))->toBe(['/old-admin/'])
            ->and($response->json('exceptions'))->toBe(['/.env.example']);
    });

    it('tries a path against the catalogue and the app\'s routes', function (array $input, array $expected) {
        Route::get('/info.php', fn () => 'info');
        probeRoutes(false);
        app(SettingsRepository::class)->put(['probes.exceptions' => ['/.env.example']]);
        probesSignIn($this);

        expect($this->postJson('/shieldon/api/components/probes/test', $input)->assertOk()->json())->toBe([...$expected, 'enabled' => true]);
    })->with([
        'a probe' => [['path' => '/%2eENV'], ['path' => '/.env', 'match' => ['group' => 'dotfiles', 'pattern' => '**/.env'], 'exception' => null, 'route' => null, 'lookup' => false, 'probe' => true]],
        'an exception' => [['path' => '/.env.example'], ['path' => '/.env.example', 'match' => ['group' => 'dotfiles', 'pattern' => '**/.env.*'], 'exception' => '/.env.example', 'route' => null, 'lookup' => false, 'probe' => false]],
        'a route of the app' => [['path' => '/info.php'], ['path' => '/info.php', 'match' => ['group' => 'server_info', 'pattern' => '**/info.php'], 'exception' => null, 'route' => '/info.php', 'lookup' => false, 'probe' => false]],
        'a route for other methods' => [['path' => '/info.php', 'method' => 'post'], ['path' => '/info.php', 'match' => ['group' => 'server_info', 'pattern' => '**/info.php'], 'exception' => null, 'route' => 'a route of /info.php for other methods', 'lookup' => false, 'probe' => false]],
        'no probe' => [['path' => '/About//Us/'], ['path' => '/about/us', 'match' => null, 'exception' => null, 'route' => null, 'lookup' => false, 'probe' => false]],
    ]);

    it('says a path a lookup route takes passes only while that route serves it', function () {
        Route::get('/{slug}', fn () => 'page');
        probeRoutes(false);
        probesSignIn($this);

        $this->postJson('/shieldon/api/components/probes/test', ['path' => '/backup'])->assertOk()
            ->assertJsonPath('route', '/{slug}')
            ->assertJsonPath('lookup', true)
            ->assertJsonPath('probe', false);
    });

    it('says the stage is off, which denies nothing', function () {
        app(SettingsRepository::class)->put(['pipeline.disabled' => ['probes']]);
        probesSignIn($this);

        $this->getJson('/shieldon/api/components/probes')->assertOk()->assertJsonPath('enabled', false);
        $this->postJson('/shieldon/api/components/probes/test', ['path' => '/.env'])->assertOk()
            ->assertJsonPath('probe', true)
            ->assertJsonPath('enabled', false);
    });

    it('refuses a path to try that is not one', function (array $input, string $field) {
        probesSignIn($this);

        $this->postJson('/shieldon/api/components/probes/test', $input)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    })->with([
        'none' => [[], 'path'],
        'no leading slash' => [['path' => '.env'], 'path'],
        'too long' => [['path' => '/'.str_repeat('a', ProbeCatalogue::MAX_PATH)], 'path'],
        'a method that is not one' => [['path' => '/.env', 'method' => 'GET /'], 'method'],
    ]);

    it('needs the permission to view the components', function () {
        probesSignIn($this, Permissions::of(['rules:view']));

        $this->getJson('/shieldon/api/components/probes')->assertForbidden();
        $this->postJson('/shieldon/api/components/probes/test', ['path' => '/.env'])->assertForbidden();
    });

    it('tries a probe in the dry run, saying the ban waits for three', function () {
        probesSignIn($this);

        $response = $this->postJson('/shieldon/api/components/trial', ['ip' => '198.51.100.9', 'path' => '/.env'])->assertOk();

        expect($response->json('stage'))->toBe('probes')
            ->and($response->json('verdict'))->toBe(['action' => 'deny', 'reason' => 'scan_probe', 'detail' => '/.env (dotfiles: **/.env)', 'ban' => ['seconds' => 86400, 'after' => 3, 'within' => 600]])
            ->and(app(RuleRepository::class)->count())->toBe(0);
    });
});

describe('the settings', function () {
    it('offer the groups each switch takes as choices, with any unknown name held', function () {
        app(SettingsRepository::class)->put(['probes.disabled_groups' => ['wordpress', 'gone'], 'probes.enabled_groups' => ['php_files']]);
        probesSignIn($this);

        $settings = collect($this->getJson('/shieldon/api/settings')->assertOk()->json('settings'))->keyBy('key');
        $on = array_values(array_diff(array_keys(DefaultCatalogue::GROUPS), DefaultCatalogue::OFF));

        expect($settings['probes.disabled_groups']['choices'])->toBe([...$on, 'gone'])
            ->and($settings['probes.disabled_groups']['value'])->toBe(['wordpress', 'gone'])
            ->and($settings['probes.disabled_groups']['default'])->toBe([])
            ->and($settings['probes.enabled_groups']['choices'])->toBe(DefaultCatalogue::OFF)
            ->and($settings['probes.enabled_groups']['value'])->toBe(['php_files'])
            ->and($settings['probes.enabled_groups']['default'])->toBe([])
            ->and($settings['probes.ban_cross_site']['value'])->toBeFalse()
            ->and($settings['honeypot.ban_cross_site']['value'])->toBeFalse()
            ->and($settings['probes.ban_after']['value'])->toBe(3);
    });

    it('offer only the names held while the catalogue cannot be read', function () {
        config()->set('shieldon.probes.catalogue', ['Bad' => ['/x']]);
        app(SettingsRepository::class)->put(['probes.disabled_groups' => ['wordpress']]);
        probesSignIn($this);

        $settings = collect($this->getJson('/shieldon/api/settings')->assertOk()->json('settings'))->keyBy('key');

        expect($settings['probes.disabled_groups']['choices'])->toBe(['wordpress'])
            ->and($settings['probes.enabled_groups']['choices'])->toBe([]);
    });

    it('store patterns, exceptions and groups the stage can use', function () {
        probesSignIn($this);

        $this->putJson('/shieldon/api/settings', ['values' => [
            'probes.disabled_groups' => ['wordpress'],
            'probes.enabled_groups' => ['php_files'],
            'probes.patterns' => ['/Old-Admin/', '**/secret*.txt'],
            'probes.exceptions' => ['/info.php'],
            'probes.ban_after' => 1,
        ], 'forget' => []])->assertOk();

        freshProbes();

        expect(app(ProbeCatalogue::class)->find('/old-admin/x')?->group)->toBe('custom')
            ->and(app(ProbeCatalogue::class)->find('/wp-login.php')?->group)->toBe('php_files')
            ->and(app(ProbeCatalogue::class)->isProbe('/info.php'))->toBeFalse()
            ->and(app(ProbeCatalogue::class)->isProbe('/random.php'))->toBeTrue();
    });

    it('refuse a pattern or a group the stage could not use, storing none of the change', function (array $values, string $field, string $message) {
        probesSignIn($this);

        $this->putJson('/shieldon/api/settings', ['values' => $values, 'forget' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message]);

        expect(app(SettingsRepository::class)->all())->toBe([]);
    })->with([
        'no leading slash' => [['probes.patterns' => ['.env']], 'probes.patterns', 'Setting "probes.patterns" does not accept ".env".'],
        'a dot segment' => [['probes.patterns' => ['/a/./env']], 'probes.patterns', 'may not hold a "." or ".." segment'],
        'a trailing dot' => [['probes.exceptions' => ['/files/report.']], 'probes.exceptions', 'may not end a segment with a dot'],
        'every path' => [['probes.exceptions' => ['/*']], 'probes.exceptions', 'at least 3 characters'],
        'a group the catalogue lacks' => [['probes.disabled_groups' => ['dotfiles', 'gone']], 'probes.disabled_groups', 'does not accept "gone": the catalogue has no such group on by default'],
        'a group off by default switched off' => [['probes.disabled_groups' => ['php_files']], 'probes.disabled_groups', 'does not accept "php_files"'],
        'a group on by default switched on' => [['probes.enabled_groups' => ['dotfiles']], 'probes.enabled_groups', 'does not accept "dotfiles": the catalogue has no such group off by default'],
        'a wait of no request' => [['probes.ban_after' => 0], 'probes.ban_after', 'must be between 1 and 100, 0 given'],
        'more patterns than the catalogue holds' => [
            ['probes.patterns' => array_map(static fn (int $n): string => '/p'.$n.'x', range(1, 4900))],
            'probes.patterns', 'A probe catalogue holds at most 5000 patterns',
        ],
        'more exceptions than the catalogue holds' => [
            ['probes.exceptions' => array_map(static fn (int $n): string => '/p'.$n.'x', range(1, 5001))],
            'probes.exceptions', 'A probe catalogue holds at most 5000 exceptions',
        ],
    ]);
});

describe('shieldon:doctor', function () {
    it('says how many patterns the stage checks', function () {
        expect(Artisan::call('shieldon:doctor'))->toBe(0)
            ->and(Artisan::output())->toMatch('/Scanner probes \d+ patterns: 10 of 11 groups on, 0 of your own; 0 exceptions \.* OK/')
            ->not->toContain('global middleware');
    });

    it('says the stage is off', function () {
        app(SettingsRepository::class)->put(['pipeline.disabled' => ['probes']]);

        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->toMatch('/Scanner probes switched off \.* OK/');

        // A config/shieldon.php published before the stage existed.
        config()->set('shieldon.stages', array_values(array_diff(config('shieldon.stages'), [ProbeRule::class])));
        app(SettingsRepository::class)->put(['pipeline.disabled' => []]);
        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->toContain('switched off: not in shieldon.stages, as in a config/shieldon.php published before it existed. Add '.ProbeRule::class.' after the honeypot');
    });

    it('fails on a stage that cannot be built, which fails every request it inspects', function (Closure $broken, string $says) {
        $broken();

        expect(Artisan::call('shieldon:doctor'))->toBe(1)
            ->and(Artisan::output())->toContain($says)->toContain('every request it inspects fails until it is fixed');
    })->with([
        'a catalogue' => [fn () => config()->set('shieldon.probes.catalogue', ['Dotfiles' => ['/.env']]), 'shieldon.probes.catalogue must map group names'],
        'added groups' => [fn () => config()->set('shieldon.probes.extra', ['custom' => ['/x-y-z']]), 'shieldon.probes.extra must map group names'],
        'a pattern' => [fn () => config()->set('shieldon.probes.extra', ['mine' => ['nope']]), 'Probe pattern "nope" must start with'],
        'a wait out of range' => [fn () => config()->set('shieldon.probes.ban_after', 0), 'shieldon.probes.ban_after must be between 1 and 100, 0 given'],
        'a window out of range' => [fn () => config()->set('shieldon.probes.ban_window', 86401), 'shieldon.probes.ban_window must be between'],
    ]);

    it('warns when nothing lets the stage see the probes no route answers', function (bool $catchUnrouted, string $says) {
        config()->set('shieldon.probes.catch_unrouted', $catchUnrouted);
        app(Kernel::class)->setGlobalMiddleware([]);

        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->toContain($says);
    })->with([
        'the middleware removed' => [true, CatchProbes::class.' is not in the global middleware'],
        'catch_unrouted off' => [false, 'shieldon.probes.catch_unrouted is off'],
    ]);

    it('says nothing of reach where the firewall runs on every request', function () {
        app(Kernel::class)->setGlobalMiddleware([FirewallMiddleware::class]);

        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->not->toContain('global middleware');
    });

    it('warns of the routes that answer a path the probes list, unless an exception covers it', function () {
        Route::get('/info.php', fn () => 'info');
        Route::get('/telescope/{view?}', fn () => 'telescope')->where('view', '[a-z]+');
        // Parameters only: whether it serves a path shows on a request.
        Route::get('/{slug}', fn () => 'page');
        probeRoutes(false);

        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->toContain('your routes answer paths the probes list')
            ->toContain('/info.php (server_info) by /info.php')
            ->toContain('/telescope (frameworks) by /telescope/{view?}')
            ->not->toContain('by /{slug}');

        app(SettingsRepository::class)->put(['probes.exceptions' => ['/info.php', '/telescope/']]);
        app(SettingsLoader::class)->refresh();
        app()->forgetInstance(Settings::class);
        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->not->toContain('your routes answer paths the probes list');
    });

    it('warns that an array counter store never lets the probes ban', function () {
        Artisan::call('shieldon:doctor');

        expect(Artisan::output())->toContain('the scanner probes never ban while probes.ban_after is above 1');
    });
});

it('builds the stage from the configuration\'s extra groups and the groups switched off', function () {
    config()->set('shieldon.probes.extra', ['legacy' => ['/old-cms/']]);
    freshProbes();
    $factory = new StageFactory(app(Settings::class));

    expect(array_keys($factory->probeGroups()))->toContain('legacy')
        ->and($factory->offProbeGroups())->toBe(['php_files']);
});

it('switches groups off as the defaults say, with the administrator\'s changes from them', function (array $disabled, array $enabled, array $off) {
    app(SettingsRepository::class)->put(['probes.disabled_groups' => $disabled, 'probes.enabled_groups' => $enabled]);
    freshProbes();

    expect((new StageFactory(app(Settings::class)))->offProbeGroups())->toBe($off);
})->with([
    'the defaults' => [[], [], ['php_files']],
    'one switched off' => [['wordpress'], [], ['php_files', 'wordpress']],
    'php_files switched on' => [[], ['php_files'], []],
    'both' => [['dotfiles'], ['php_files'], ['dotfiles']],
    // A name the defaults lose, or never had, changes nothing.
    'a name gone' => [['gone'], ['gone_too'], ['php_files', 'gone']],
]);

it('answers a catch-all route\'s probe from the container of the request in flight', function () {
    Route::fallback(fn () => 'fallback');
    // As Octane makes the sandbox of each request.
    $sandbox = clone app();
    $sandbox->instance('app', $sandbox);
    $sandbox->instance(Container::class, $sandbox);
    $sandbox->bind(ProbeCatalogue::class, fn () => throw new RuntimeException('The sandbox was asked.'));
    $request = Request::create('/.env');
    $route = app('router')->getRoutes()->match($request);
    Container::setInstance($sandbox);

    try {
        expect(fn () => app('events')->dispatch(new RouteMatched($route, $request)))->toThrow(RuntimeException::class, 'The sandbox was asked.');
    } finally {
        Container::setInstance(app());
    }
});

it('inspects a request whose host Symfony refuses, its probes taking no route of the app', function () {
    $this->withServerVariables(['REMOTE_ADDR' => PROBE_CLIENT]);
    Request::setTrustedHosts(['^localhost$']);

    try {
        $visitor = app(VisitorFactory::class)->fromRequest(Request::create('http://evil.test/.env'));

        expect($visitor->host)->toBeNull()
            ->and((new RouterPaths(app('router')))->answering($visitor))->toBeNull();
    } finally {
        Request::setTrustedHosts([]);
    }
});
