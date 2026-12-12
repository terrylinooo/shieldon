<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Laravel\Http\VerdictResponder;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Tests\Laravel\Fixtures\DenyEveryone;

beforeEach(function () {
    Route::middleware('shieldon')->get('/protected', fn () => 'welcome');
});

it('lets visitors through when no stage objects', function () {
    $this->get('/protected')->assertOk()->assertSee('welcome');
});

it('blocks visitors denied by a configured stage', function () {
    config()->set('shieldon.stages', [DenyEveryone::class]);
    Event::fake([VisitorBlocked::class]);

    $this->get('/protected')->assertForbidden();

    Event::assertDispatched(VisitorBlocked::class);
});

it('answers JSON clients with the verdict', function () {
    config()->set('shieldon.stages', [DenyEveryone::class]);

    $this->getJson('/protected')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Access denied.', 'action' => 'deny']);
});

it('does nothing when disabled', function () {
    config()->set('shieldon.enabled', false);
    config()->set('shieldon.stages', [DenyEveryone::class]);

    $this->get('/protected')->assertOk();
});

it('does not read the settings when disabled', function () {
    config()->set('shieldon.enabled', false);
    Schema::drop('shieldon_settings');
    Cache::forget(SettingsLoader::CACHE_KEY);

    $this->withoutExceptionHandling()->get('/protected')->assertOk()->assertSee('welcome');
});

it('fails closed while the settings table is missing', function () {
    Schema::drop('shieldon_settings');
    Cache::forget(SettingsLoader::CACHE_KEY);

    $this->get('/protected')->assertServerError();
});

it('rejects a configured stage that does not implement Stage', function () {
    config()->set('shieldon.stages', [stdClass::class]);

    $this->withoutExceptionHandling()->get('/protected');
})->throws(InvalidConfig::class, 'shieldon.stages: stdClass must be the name of a class implementing '.Stage::class.'.');

it('rejects a stage list that is not a list', function () {
    config()->set('shieldon.stages', DenyEveryone::class);

    $this->withoutExceptionHandling()->get('/protected');
})->throws(InvalidConfig::class, 'shieldon.stages must be a list of class names.');

it('builds the responder only for a request it blocks', function () {
    $this->app->bind(VerdictResponder::class, fn () => throw new LogicException('The responder was built.'));

    $this->withoutExceptionHandling()->get('/protected')->assertOk();
});

it('lets only the configured challenge path skip the firewall, taken literally', function () {
    config()->set('shieldon.stages', [DenyEveryone::class]);
    config()->set('shieldon.captcha.route.path', 'shieldon/*');
    Route::middleware('shieldon')->post('/shieldon/anything', fn () => 'reached');

    $this->post('/shieldon/anything')->assertForbidden();
});
