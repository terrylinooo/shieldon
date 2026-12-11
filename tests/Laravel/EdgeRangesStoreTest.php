<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Laravel\Storage\EdgeRangesStore;

beforeEach(function () {
    $this->cache = new Repository(new ArrayStore);
    $this->store = fn (?Repository $cache = null): EdgeRangesStore => new EdgeRangesStore(app('db'), app(Clock::class), $cache);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('uses the shipped ranges until a copy is stored, and reads the table once per cache lifetime', function () {
    $store = ($this->store)($this->cache);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    expect($store->ranges(TrustedEdge::Cloudflare))->toEqual(EdgeRanges::shipped(TrustedEdge::Cloudflare))
        ->and(($this->store)($this->cache)->ranges(TrustedEdge::Cloudflare)->refreshed)->toBeFalse()
        ->and($queries)->toBe(1);
});

it('stores a copy every server reads, the cache first', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 20, 8));
    $stored = ($this->store)($this->cache)->put(TrustedEdge::Aws, ['15.158.0.0/16', '15.158.0.0/16'], '2026-12-20', 'https://ip-ranges.amazonaws.com/ip-ranges.json');
    $row = DB::table('shieldon_files')->where('name', 'edge-ranges.aws')->first();

    expect($stored->ranges)->toBe(['15.158.0.0/16'])
        ->and($stored->refreshed)->toBeTrue()
        ->and($row->type)->toBe('application/json')
        ->and((int) $row->updated_at)->toBe(Carbon::now()->getTimestamp())
        ->and(json_decode($row->content, true)['source'])->toBe('https://ip-ranges.amazonaws.com/ip-ranges.json')
        ->and($this->cache->get('shieldon:edge-ranges:aws'))->toBe(['data' => json_decode($row->content, true)])
        // Without a cache, the table itself.
        ->and(($this->store)()->ranges(TrustedEdge::Aws))->toEqual($stored);
});

it('reads the table again for a corrupt cache entry', function () {
    ($this->store)()->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-20', 'x');
    $this->cache->put('shieldon:edge-ranges:aws', 'garbage', 60);

    expect(($this->store)($this->cache)->ranges(TrustedEdge::Aws)->ranges)->toBe(['15.158.0.0/16']);
});

it('falls back to the shipped ranges, and says why, when the copy is broken or unreadable', function (Closure $break, string $problem) {
    $break();
    $ranges = ($this->store)($this->cache)->ranges(TrustedEdge::Aws);

    expect($ranges->refreshed)->toBeFalse()
        ->and($ranges->ranges)->toBe(EdgeRanges::shipped(TrustedEdge::Aws)->ranges)
        ->and($ranges->problem)->toContain($problem)
        ->and($ranges->problem)->toEndWith('the ranges Shieldon ships are used instead');
})->with([
    'not JSON' => [fn () => DB::table('shieldon_files')->insert(['name' => 'edge-ranges.aws', 'type' => 'application/json', 'content' => '{', 'updated_at' => 0]), 'could not be used (not a list of ranges written by Shieldon)'],
    'an invalid range' => [fn () => DB::table('shieldon_files')->insert(['name' => 'edge-ranges.aws', 'type' => 'application/json', 'content' => '{"updated":"x","source":"y","ranges":["0.0.0.0/0"]}', 'updated_at' => 0]), 'is wider than any'],
    'no table' => [fn () => Schema::drop('shieldon_files'), 'the shieldon_files table cannot be read (Illuminate\Database\QueryException)'],
]);

it('drops the cached copy when it cannot write the new one', function () {
    $cache = Mockery::mock(Repository::class);
    $cache->shouldReceive('put')->andThrow(new RuntimeException('cache down'));
    $cache->shouldReceive('forget')->once()->with('shieldon:edge-ranges:aws');

    ($this->store)($cache)->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-20', 'x');
})->throws(RuntimeException::class, 'The ranges are stored in the files table, but the settings cache store could not take them (RuntimeException: cache down)');

it('still says the database copy is stored when the cache store is down', function () {
    $cache = Mockery::mock(Repository::class);
    $cache->shouldReceive('put')->andThrow(new RuntimeException('cache down'));
    $cache->shouldReceive('forget')->once()->andThrow(new RuntimeException('cache down'));

    ($this->store)($cache)->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-20', 'x');
})->throws(RuntimeException::class, 'The ranges are stored in the files table, but the settings cache store could not take them (RuntimeException: cache down)');

it('refuses an invalid range', function () {
    ($this->store)()->put(TrustedEdge::Aws, ['nope'], '2026-12-20', 'x');
})->throws(InvalidArgumentException::class);

it('caches nothing when the settings cache is off', function () {
    config()->set('shieldon.settings.cache_ttl', 0);
    config()->set('shieldon.trusted_proxies.preset', 'aws');
    app(EdgeRangesStore::class)->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-20', 'x');

    expect(app('cache')->store()->get('shieldon:edge-ranges:aws'))->toBeNull()
        ->and(app(EdgeRangesStore::class)->ranges(TrustedEdge::Aws)->ranges)->toBe(['15.158.0.0/16']);
});

it('keeps when an administrator edited the copy', function () {
    $stored = ($this->store)($this->cache)->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-20', 'x', '2026-12-21');

    expect($stored->edited)->toBe('2026-12-21')
        ->and(($this->store)()->ranges(TrustedEdge::Aws)->edited)->toBe('2026-12-21');
});

it('forgets a copy, so every server goes back to the shipped ranges', function () {
    $store = ($this->store)($this->cache);
    $store->put(TrustedEdge::Aws, ['15.158.0.0/16'], '2026-12-20', 'x');
    $other = ($this->store)($this->cache);
    $other->ranges(TrustedEdge::Aws);

    expect($store->forget(TrustedEdge::Aws))->toEqual(EdgeRanges::shipped(TrustedEdge::Aws))
        ->and(DB::table('shieldon_files')->where('name', 'edge-ranges.aws')->exists())->toBeFalse()
        ->and($this->cache->get('shieldon:edge-ranges:aws'))->toBe(['data' => null])
        ->and($store->ranges(TrustedEdge::Aws)->refreshed)->toBeFalse()
        ->and(($this->store)()->forget(TrustedEdge::Aws)->refreshed)->toBeFalse();
});

it('says when a copy cannot be forgotten', function (Closure $break, string $message) {
    $store = ($this->store)($break());

    expect(fn () => $store->forget(TrustedEdge::Aws))->toThrow(RuntimeException::class, $message);
})->with([
    'no table' => [function () {
        Schema::drop('shieldon_files');

        return null;
    }, 'could not be deleted from the files table'],
    'cache down' => [function () {
        $cache = Mockery::mock(Repository::class);
        $cache->shouldReceive('put')->andThrow(new RuntimeException('cache down'));

        return $cache;
    }, 'could not take the change'],
]);
