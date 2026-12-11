<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Storage\EdgeRangesStore;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/shieldon-laravel-ranges-'.bin2hex(random_bytes(6));
    // A shared store, as on several servers: the array store lives as long
    // as the test's container.
    config()->set('shieldon.settings.cache_store', 'array');
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->dir);
    Carbon::setTestNow();
});

function edgeRequest(string $remote, array $headers): Request
{
    $server = ['REMOTE_ADDR' => $remote];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return Request::create('/page', 'GET', [], [], [], $server);
}

describe('VisitorFactory', function () {
    it('leaves the client IP to TrustProxies without a preset', function () {
        $visitor = app(VisitorFactory::class)->fromRequest(edgeRequest('173.245.48.1', ['CF-Connecting-IP' => '8.8.8.8']));

        expect($visitor->ip)->toBe('173.245.48.1');
    });

    it('reads Cloudflare\'s header, only from Cloudflare', function () {
        config()->set('shieldon.trusted_proxies.preset', 'cloudflare');
        $factory = app(VisitorFactory::class);

        expect($factory->fromRequest(edgeRequest('173.245.48.1', ['CF-Connecting-IP' => '8.8.8.8']))->ip)->toBe('8.8.8.8')
            ->and($factory->fromRequest(edgeRequest('9.9.9.9', ['CF-Connecting-IP' => '8.8.8.8']))->ip)->toBe('9.9.9.9');
    });

    it('trusts the proxies listed next to the edge, and a refreshed list', function () {
        config()->set('shieldon.trusted_proxies.preset', 'gcp');
        config()->set('shieldon.trusted_proxies.proxies', ['10.0.0.0/8']);
        app(EdgeRangesStore::class)->put(TrustedEdge::Google, ['35.191.0.0/16'], '2026-12-12', 'x');

        $visitor = app(VisitorFactory::class)->fromRequest(edgeRequest('10.1.2.3', ['X-Forwarded-For' => '6.6.6.6, 8.8.8.8, 34.1.1.1, 35.191.0.9']));

        expect($visitor->ip)->toBe('8.8.8.8');
    });

    it('names an address of none when the request has none', function () {
        $request = Request::create('/page');
        $request->server->remove('REMOTE_ADDR');

        expect((new VisitorFactory)->fromRequest($request)->ip)->toBe('0.0.0.0')
            ->and(VisitorFactory::fromConfig(tap(config(), fn ($c) => $c->set('shieldon.trusted_proxies.preset', 'aws')), app(EdgeRangesStore::class))->fromRequest($request)->ip)->toBe('0.0.0.0');
    });

    it('follows a refresh in a long-running worker, within a minute', function () {
        Carbon::setTestNow(Carbon::create(2026, 12, 20));
        config()->set('shieldon.trusted_proxies.preset', 'cloudflare');
        $factory = app(VisitorFactory::class);
        $request = edgeRequest('198.51.100.7', ['CF-Connecting-IP' => '8.8.8.8']);

        expect($factory->fromRequest($request)->ip)->toBe('198.51.100.7');

        // Another server refreshes the shared copy.
        (new EdgeRangesStore(app('db'), app(Clock::class), app('cache')->store('array')))->put(TrustedEdge::Cloudflare, ['198.51.100.0/24'], '2026-12-20', 'x');

        expect($factory->fromRequest($request)->ip)->toBe('198.51.100.7');

        Carbon::setTestNow(Carbon::create(2026, 12, 20, 0, 1));

        expect($factory->fromRequest($request)->ip)->toBe('8.8.8.8')
            ->and($factory->fromRequest(edgeRequest('173.245.48.1', ['CF-Connecting-IP' => '8.8.8.8']))->ip)->toBe('173.245.48.1');
    });

    it('refuses an unknown preset', function () {
        config()->set('shieldon.trusted_proxies.preset', 'akamai');

        app(VisitorFactory::class);
    })->throws(InvalidArgumentException::class, 'cloudflare, aws, google (or gcp) or azure');
});

describe('shieldon:edge-ranges', function () {
    it('fetches Cloudflare\'s ranges and stores them where every server reads them', function () {
        Carbon::setTestNow(Carbon::create(2026, 12, 20));
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32']], 'success' => true])]);

        $this->artisan('shieldon:edge-ranges', ['preset' => 'cloudflare'])
            ->expectsOutputToContain('Wrote 2 Cloudflare ranges to the database, for every server.')
            ->assertSuccessful();

        // A server whose cache does not hold them yet reads the table.
        $ranges = (new EdgeRangesStore(app('db'), app(Clock::class)))->ranges(TrustedEdge::Cloudflare);

        expect($ranges->ranges)->toBe(['173.245.48.0/20', '2400:cb00::/32'])
            ->and($ranges->updated)->toBe('2026-12-20')
            ->and($ranges->source)->toBe('https://api.cloudflare.com/client/v4/ips')
            ->and($ranges->refreshed)->toBeTrue();
    });

    it('takes the configured preset', function () {
        config()->set('shieldon.trusted_proxies.preset', 'aws');
        Http::fake(['ip-ranges.amazonaws.com/*' => Http::response(['prefixes' => [['ip_prefix' => '15.158.0.0/16', 'service' => 'CLOUDFRONT_ORIGIN_FACING']], 'ipv6_prefixes' => []])]);

        $this->artisan('shieldon:edge-ranges')->assertSuccessful();

        expect(app(EdgeRangesStore::class)->ranges(TrustedEdge::Aws)->ranges)->toBe(['15.158.0.0/16']);
    });

    it('says when the ranges cannot be stored', function () {
        Schema::drop('shieldon_files');
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => []]])]);

        $this->artisan('shieldon:edge-ranges', ['preset' => 'cloudflare'])
            ->expectsOutputToContain('The ranges could not be stored in the files table')
            ->assertFailed();
    });

    it('reads Azure\'s file from --file into --path', function () {
        $file = $this->dir.'-tags.json';
        file_put_contents($file, json_encode(['values' => [['name' => 'AzureFrontDoor.Backend', 'properties' => ['addressPrefixes' => ['13.73.248.8/29']]]]]));

        try {
            $this->artisan('shieldon:edge-ranges', ['preset' => 'azure', '--file' => $file, '--path' => $this->dir.'/other'])->assertSuccessful();
        } finally {
            unlink($file);
        }

        expect(EdgeRanges::load(TrustedEdge::Azure, $this->dir.'/other')->source)->toBe(EdgeRanges::AZURE_DOWNLOAD)
            ->and(app(EdgeRangesStore::class)->ranges(TrustedEdge::Azure)->refreshed)->toBeFalse();
    });

    it('says what it cannot do', function (array $arguments, string $message, bool $succeeds) {
        Http::fake(['*' => Http::response('down', 503)]);

        $command = $this->artisan('shieldon:edge-ranges', $arguments)->expectsOutputToContain($message);
        $succeeds ? $command->assertSuccessful() : $command->assertFailed();
    })->with([
        'no preset' => [[], 'Name a preset (cloudflare, aws or azure)', false],
        'unknown' => [['preset' => 'akamai'], 'cloudflare, aws, google (or gcp) or azure', false],
        'Google' => [['preset' => 'google'], 'Google publishes no list', true],
        'Azure without a file' => [['preset' => 'azure'], 'pass it with --file', false],
        'an error' => [['preset' => 'cloudflare'], 'https://api.cloudflare.com/client/v4/ips answered with HTTP 503.', false],
        'a missing file' => [['preset' => 'cloudflare', '--file' => '/nonexistent/file'], '/nonexistent/file cannot be read.', false],
    ]);
});

describe('shieldon:doctor', function () {
    beforeEach(function () {
        config()->set('cache.default', 'file');
        config()->set('queue.default', 'database');
    });

    it('says the client IP is left to TrustProxies without a preset', function () {
        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('none: the client IP is Request::ip() (TrustProxies)')
            ->assertSuccessful();
    });

    it('says which edge and ranges are trusted', function () {
        Carbon::setTestNow(Carbon::create(2026, 12, 20));
        config()->set('shieldon.trusted_proxies.preset', 'cloudflare');
        app(EdgeRangesStore::class)->put(TrustedEdge::Cloudflare, ['173.245.48.0/20'], '2026-12-12', 'x');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Cloudflare, client IP from CF-Connecting-IP, 1 ranges published 2026-12-12 (refreshed, shared by every server)')
            ->doesntExpectOutputToContain('older than')
            ->assertSuccessful();
    });

    it('warns about a broken stored copy, old ranges and a ranges_path no longer read', function () {
        Carbon::setTestNow(Carbon::create(2030, 1, 1));
        config()->set('shieldon.trusted_proxies.preset', 'aws');
        config()->set('shieldon.trusted_proxies.ranges_path', $this->dir);
        DB::table('shieldon_files')->insert(['name' => 'edge-ranges.aws', 'type' => 'application/json', 'content' => '{"updated":1}', 'updated_at' => 0]);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('(shipped with Shieldon)')
            ->expectsOutputToContain('the refreshed ranges in the shieldon_files table could not be used')
            ->expectsOutputToContain('shieldon.trusted_proxies.ranges_path is no longer read')
            ->expectsOutputToContain('older than 90 days: run "php artisan shieldon:edge-ranges"')
            ->assertSuccessful();
    });

    it('never calls Google\'s documented ranges old', function () {
        Carbon::setTestNow(Carbon::create(2030, 1, 1));
        config()->set('shieldon.trusted_proxies.preset', 'google');

        $this->artisan('shieldon:doctor')
            ->doesntExpectOutputToContain('older than')
            ->assertSuccessful();
    });

    it('fails on a preset it does not know', function () {
        config()->set('shieldon.trusted_proxies.preset', 'akamai');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('The trusted proxy preset must be cloudflare')
            ->assertFailed();
    });
});
