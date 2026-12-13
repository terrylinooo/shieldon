<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Shieldon\Laravel\Http\Middleware\AuthorizePanel;
use Shieldon\Laravel\Http\Middleware\PanelHeaders;
use Shieldon\Laravel\Http\Middleware\RequirePermission;
use Shieldon\Laravel\Http\Panel\PanelAssets;
use Shieldon\Laravel\ShieldonServiceProvider;

beforeEach(function () {
    // These tests sign in as the app's users, through the viewShieldon gate.
    config()->set('shieldon.panel.auth', 'gate');
    Gate::define('viewShieldon', fn (GenericUser $user): bool => true);
    $this->admin = new GenericUser(['id' => 1]);
    $this->published = public_path(PanelAssets::PUBLIC_PATH);
    $this->files = new Filesystem;
});

afterEach(function () {
    $this->files->deleteDirectory($this->published);
});

/**
 * Publish a manifest naming one script and one stylesheet.
 */
function publishManifest(string $directory, string $file = 'assets/main-abc.js'): void
{
    (new Filesystem)->ensureDirectoryExists($directory);
    file_put_contents($directory.'/manifest.json', json_encode([
        PanelAssets::ENTRY => ['file' => $file, 'css' => ['assets/main-abc.css'], 'isEntry' => true],
    ]));
}

it('serves the SPA with its settings on every panel page', function (string $page) {
    publishManifest($this->published);

    $response = $this->actingAs($this->admin)->withSession(['_token' => 'csrf-token'])->get('/shieldon'.$page)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
        ->assertSee('<div id="shieldon-panel">', false)
        ->assertSee('<meta name="color-scheme" content="light">', false)
        ->assertDontSee('prefers-color-scheme', false)
        ->assertDontSee('class="dark"', false)
        ->assertDontSee(' style="', false)
        ->assertSee('<script type="module" src="http://localhost/vendor/shieldon/assets/main-abc.js"', false)
        ->assertSee('<link rel="stylesheet" href="http://localhost/vendor/shieldon/assets/main-abc.css"', false)
        ->assertSee('<link rel="icon" type="image/png" sizes="32x32" href="http://localhost/vendor/shieldon/favicon-32.png">', false)
        ->assertSee('<link rel="icon" type="image/svg+xml" sizes="any" href="http://localhost/vendor/shieldon/favicon.svg">', false)
        ->assertSee('<link rel="apple-touch-icon" href="http://localhost/vendor/shieldon/apple-touch-icon.png">', false)
        ->assertDontSee('href="data:,"', false);

    preg_match('#<script type="application/json" id="shieldon-panel-config">(.*?)</script>#s', $response->getContent(), $match);

    expect(json_decode($match[1], true))->toBe([
        'basePath' => '/shieldon',
        'apiPath' => '/shieldon/api',
        'csrfToken' => 'csrf-token',
        'locale' => 'en',
        'appName' => 'Laravel',
        'logo' => ['url' => null, 'custom' => false, 'max_bytes' => 262144],
        'auth' => 'gate',
    ]);
})->with(['', '/', '/rules', '/logs', '/edge', '/edge/blocklist/cloudflare', '/edge/ranges/aws', '/settings']);

it('forbids framing the panel and its API, refusals included', function () {
    foreach (['/shieldon', '/shieldon/settings', '/shieldon/api/dashboard'] as $uri) {
        $this->actingAs($this->admin)->get($uri)
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
    }

    Gate::define('viewShieldon', fn (GenericUser $user): bool => false);

    $this->actingAs($this->admin)->get('/shieldon/api/rules')
        ->assertForbidden()
        ->assertHeader('X-Frame-Options', 'DENY');
});

it('puts the CSP nonce on its style, stylesheets and script', function () {
    publishManifest($this->published);
    app(Vite::class)->useCspNonce('n0nce');

    $html = $this->actingAs($this->admin)->get('/shieldon')->getContent();

    expect($html)->toMatch('#<style\s+nonce="n0nce"\s*>#')
        ->toMatch('#main-abc\.css"\s+nonce="n0nce"\s*>#')
        ->toMatch('#main-abc\.js"\s+nonce="n0nce"\s*></script>#');
});

it('serves no other page', function () {
    $this->actingAs($this->admin)->get('/shieldon/people')->assertNotFound();
});

it('says how to publish the files when they are missing or out of date', function () {
    $this->actingAs($this->admin)->get('/shieldon')
        ->assertOk()
        ->assertSee('The panel&#039;s files are not published yet.', false)
        ->assertSee('php artisan vendor:publish --tag=shieldon-assets --force')
        ->assertDontSee('<script type="module"', false);

    publishManifest($this->published, 'assets/old.js');

    $this->actingAs($this->admin)->get('/shieldon')
        ->assertSee('The panel&#039;s published files are out of date.', false);

    $this->files->copyDirectory(__DIR__.'/../../public', $this->published);

    $this->actingAs($this->admin)->get('/shieldon')
        ->assertDontSee('vendor:publish')
        ->assertSee('<script type="module"', false);
});

it('speaks the app locale', function () {
    app()->setLocale('zh_TW');

    $this->actingAs($this->admin)->get('/shieldon')
        ->assertSee('<html lang="zh-TW" dir="ltr">', false)
        ->assertSee('管理面板的檔案還沒有發佈')
        ->assertSee('"locale":"zh_TW"', false);
});

it('lays the shell out right to left in a language written so, its command left to right', function () {
    app()->setLocale('ar');

    $this->actingAs($this->admin)->get('/shieldon')
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('<code dir="ltr">php artisan vendor:publish --tag=shieldon-assets --force</code>', false)
        ->assertSee('"locale":"ar"', false);
});

it('puts the panel at the configured path and domain, or nowhere', function () {
    $register = function (array $panel): Router {
        config()->set('shieldon.panel', [...config('shieldon.panel'), ...$panel]);
        $router = new Router(app('events'), app());
        (new ShieldonServiceProvider(app()))->boot($router);
        $router->getRoutes()->refreshNameLookups();

        return $router;
    };

    $routes = $register(['path' => '/admin/firewall/', 'domain' => 'admin.example.com', 'middleware' => ['web', 'auth']])->getRoutes();

    expect($routes->getByName('shieldon.panel.shell')?->uri())->toBe('admin/firewall/{page?}')
        ->and($routes->getByName('shieldon.panel.api.rules.update')?->uri())->toBe('admin/firewall/api/rules/{ip}')
        ->and($routes->getByName('shieldon.panel.api.dashboard')?->getDomain())->toBe('admin.example.com')
        ->and($routes->getByName('shieldon.panel.api.logs')?->gatherMiddleware())->toBe([PanelHeaders::class, 'web', 'auth', AuthorizePanel::class, RequirePermission::class.':logs:view'])
        ->and($register(['domain' => ''])->getRoutes()->getByName('shieldon.panel.shell')?->getDomain())->toBeNull()
        ->and($register(['enabled' => false])->getRoutes()->getByName('shieldon.panel.shell'))->toBeNull();

    foreach (['', '/'] as $path) {
        expect(fn () => $register(['enabled' => true, 'path' => $path]))->toThrow(InvalidArgumentException::class, 'shieldon.panel.path must not be empty');
    }
});

it('leaves its routes to the route cache once the routes are cached', function () {
    // What Application::routesAreCached() remembers once it finds the cache file.
    app()->instance('routes.cached', true);

    $router = new Router(app('events'), app());
    (new ShieldonServiceProvider(app()))->boot($router);

    expect($router->getRoutes()->count())->toBe(0)
        ->and(Gate::has(AuthorizePanel::ABILITY))->toBeTrue();
});
