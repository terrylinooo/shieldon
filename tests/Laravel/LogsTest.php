<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Laravel\Jobs\StoreLogEntry;
use Shieldon\Tests\Laravel\Fixtures\BlockWpLoginProbes;
use Shieldon\Tests\Laravel\Fixtures\DenyEveryone;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    Route::middleware('shieldon')->get('/open', fn () => 'open');
    config()->set('shieldon.stages', [DenyEveryone::class]);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('logs every blocked request with the time of the request', function () {
    $this->withHeader('User-Agent', 'curl/8')->get('/page?x=1')->assertForbidden();

    $entries = app(LogRepository::class)->query(new LogQuery);

    expect($entries)->toHaveCount(1)
        ->and($entries[0])
        ->ip->toBe('127.0.0.1')
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::IpDenied)
        ->path->toBe('/page')
        ->userAgent->toBe('curl/8')
        ->occurredAt->getTimestamp()->toBe(1_700_000_000);
});

it('logs a block by a stage of your own as a custom rule with its detail', function () {
    config()->set('shieldon.stages', [BlockWpLoginProbes::class]);
    Route::middleware('shieldon')->get('/wp-login.php', fn () => 'login');

    $this->get('/page')->assertOk();
    $this->get('/wp-login.php')->assertForbidden();

    $entries = app(LogRepository::class)->query(new LogQuery);

    expect($entries)->toHaveCount(1)
        ->and($entries[0])
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::CustomRule)
        ->detail->toBe('probe for WordPress')
        ->path->toBe('/wp-login.php');
});

it('logs nothing for a visitor let through', function () {
    config()->set('shieldon.stages', []);

    $this->get('/open')->assertOk();

    expect(app(LogRepository::class)->count(new LogQuery))->toBe(0);
});

it('writes the log entry in a queued job on the configured queue', function () {
    Bus::fake();
    config()->set('shieldon.logs.queue', ['connection' => 'redis', 'name' => 'shieldon']);

    $this->get('/page')->assertForbidden();

    Bus::assertDispatched(StoreLogEntry::class, fn (StoreLogEntry $job) => $job->connection === 'redis'
        && $job->queue === 'shieldon'
        && $job->entry->reason === Reason::IpDenied);
    expect(app(LogRepository::class)->count(new LogQuery))->toBe(0);
});

it('uses the default queue for empty environment values', function () {
    Bus::fake();
    config()->set('shieldon.logs.queue', ['connection' => '', 'name' => '']);

    $this->get('/page');

    Bus::assertDispatched(StoreLogEntry::class, fn (StoreLogEntry $job) => $job->connection === null && $job->queue === null);
});

it('logs nothing when logging is off', function () {
    Bus::fake();
    config()->set('shieldon.logs.enabled', 'false');

    $this->get('/page')->assertForbidden();

    Bus::assertNotDispatched(StoreLogEntry::class);
});

it('still shows the block page when the entry cannot be queued or written', function () {
    Exceptions::fake();
    config()->set('queue.default', 'sync');
    Schema::drop('shieldon_logs');

    $this->get('/page')->assertForbidden();

    Exceptions::assertReported(QueryException::class);
});
