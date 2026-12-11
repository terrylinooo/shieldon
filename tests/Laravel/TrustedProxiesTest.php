<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Laravel\Http\VisitorFactory;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/shieldon-laravel-ranges-'.bin2hex(random_bytes(6));
    config()->set('shieldon.trusted_proxies.ranges_path', $this->dir);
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
        EdgeRanges::write(TrustedEdge::Google, ['35.191.0.0/16'], '2026-12-12', 'x', $this->dir);

        $visitor = app(VisitorFactory::class)->fromRequest(edgeRequest('10.1.2.3', ['X-Forwarded-For' => '6.6.6.6, 8.8.8.8, 34.1.1.1, 35.191.0.9']));

        expect($visitor->ip)->toBe('8.8.8.8');
    });

    it('names an address of none when the request has none', function () {
        $request = Request::create('/page');
        $request->server->remove('REMOTE_ADDR');

        expect((new VisitorFactory)->fromRequest($request)->ip)->toBe('0.0.0.0')
            ->and(VisitorFactory::fromConfig(tap(config(), fn ($c) => $c->set('shieldon.trusted_proxies.preset', 'aws')), $this->dir)->fromRequest($request)->ip)->toBe('0.0.0.0');
    });

    it('refuses an unknown preset', function () {
        config()->set('shieldon.trusted_proxies.preset', 'akamai');

        app(VisitorFactory::class);
    })->throws(InvalidArgumentException::class, 'cloudflare, aws, google (or gcp) or azure');
});

describe('shieldon:edge-ranges', function () {
    it('fetches Cloudflare\'s ranges and writes them where the firewall reads them', function () {
        Carbon::setTestNow(Carbon::create(2026, 12, 20));
        Http::fake(['api.cloudflare.com/*' => Http::response(['result' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32']], 'success' => true])]);

        $this->artisan('shieldon:edge-ranges', ['preset' => 'cloudflare'])
            ->expectsOutputToContain('Wrote 2 Cloudflare ranges to')
            ->assertSuccessful();

        $ranges = EdgeRanges::load(TrustedEdge::Cloudflare, $this->dir);

        expect($ranges->ranges)->toBe(['173.245.48.0/20', '2400:cb00::/32'])
            ->and($ranges->updated)->toBe('2026-12-20')
            ->and($ranges->source)->toBe('https://api.cloudflare.com/client/v4/ips')
            ->and($ranges->refreshed)->toBeTrue();
    });

    it('takes the configured preset, and the storage path by default', function () {
        config()->set('shieldon.trusted_proxies.preset', 'aws');
        config()->set('shieldon.trusted_proxies.ranges_path', null);
        Http::fake(['ip-ranges.amazonaws.com/*' => Http::response(['prefixes' => [['ip_prefix' => '15.158.0.0/16', 'service' => 'CLOUDFRONT_ORIGIN_FACING']], 'ipv6_prefixes' => []])]);

        try {
            $this->artisan('shieldon:edge-ranges')->assertSuccessful();

            expect(EdgeRanges::load(TrustedEdge::Aws, storage_path('app/shieldon/edge-ranges'))->ranges)->toBe(['15.158.0.0/16']);
        } finally {
            (new Filesystem)->deleteDirectory(storage_path('app/shieldon'));
        }
    });

    it('reads Azure\'s file from --file into --path', function () {
        $file = $this->dir.'-tags.json';
        file_put_contents($file, json_encode(['values' => [['name' => 'AzureFrontDoor.Backend', 'properties' => ['addressPrefixes' => ['13.73.248.8/29']]]]]));

        try {
            $this->artisan('shieldon:edge-ranges', ['preset' => 'azure', '--file' => $file, '--path' => $this->dir.'/other'])->assertSuccessful();
        } finally {
            unlink($file);
        }

        expect(EdgeRanges::load(TrustedEdge::Azure, $this->dir.'/other')->source)->toBe(EdgeRanges::AZURE_DOWNLOAD);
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
        EdgeRanges::write(TrustedEdge::Cloudflare, ['173.245.48.0/20'], '2026-12-12', 'x', $this->dir);

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('Cloudflare, client IP from CF-Connecting-IP, 1 ranges published 2026-12-12 (refreshed)')
            ->doesntExpectOutputToContain('older than')
            ->assertSuccessful();
    });

    it('warns about a broken refreshed file and old ranges', function () {
        Carbon::setTestNow(Carbon::create(2030, 1, 1));
        config()->set('shieldon.trusted_proxies.preset', 'aws');
        mkdir($this->dir);
        file_put_contents($this->dir.'/aws.php', '<?php return 1;');

        $this->artisan('shieldon:doctor')
            ->expectsOutputToContain('(shipped with Shieldon)')
            ->expectsOutputToContain('aws.php could not be used')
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
