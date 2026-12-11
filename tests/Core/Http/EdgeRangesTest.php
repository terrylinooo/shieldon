<?php

declare(strict_types=1);

use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Core\Http\ProxyRanges;
use Shieldon\Core\Http\VisitorFactory;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/shieldon-ranges-'.bin2hex(random_bytes(6));
});

afterEach(function () {
    foreach (is_dir($this->dir) ? scandir($this->dir) : [] as $name) {
        if (is_file($this->dir.'/'.$name)) {
            unlink($this->dir.'/'.$name);
        }
    }

    if (is_dir($this->dir)) {
        rmdir($this->dir);
    }
});

it('names the edges, Google also as gcp', function () {
    expect(TrustedEdge::fromName(' Cloudflare '))->toBe(TrustedEdge::Cloudflare)
        ->and(TrustedEdge::fromName('gcp'))->toBe(TrustedEdge::Google)
        ->and(TrustedEdge::Cloudflare->header())->toBe('CF-Connecting-IP')
        ->and(TrustedEdge::Azure->header())->toBe('X-Azure-SocketIP')
        ->and(TrustedEdge::Aws->header())->toBe('X-Forwarded-For')
        ->and(TrustedEdge::Google->trailingHops())->toBe(1)
        ->and(TrustedEdge::Aws->trailingHops())->toBe(0)
        ->and(array_map(fn (TrustedEdge $edge) => $edge->label(), TrustedEdge::cases()))
        ->toBe(['Cloudflare', 'Amazon CloudFront', 'Google Cloud Load Balancing', 'Azure Front Door']);
});

it('refuses an unknown edge', function () {
    TrustedEdge::fromName('akamai');
})->throws(InvalidArgumentException::class, 'cloudflare, aws, google (or gcp) or azure, "akamai" given');

it('ships every edge\'s ranges, written as export() writes them', function (TrustedEdge $edge) {
    $ranges = EdgeRanges::load($edge);
    $file = EdgeRanges::file($edge, __DIR__.'/../../../src/Core/Http/EdgeRanges');

    expect($ranges->ranges)->not->toBeEmpty()
        ->and($ranges->refreshed)->toBeFalse()
        ->and($ranges->problem)->toBeNull()
        ->and($ranges->updated)->toMatch('/^\d{4}-\d{2}-\d{2}\z/')
        ->and(EdgeRanges::export($edge, $ranges->ranges, $ranges->updated, $ranges->source))->toBe(file_get_contents($file));
})->with(TrustedEdge::cases());

it('ships the ranges Google documents for its load balancers', function () {
    expect(EdgeRanges::load(TrustedEdge::Google)->ranges)->toBe(['35.191.0.0/16', '130.211.0.0/22', '2600:2d00:1:1::/64']);
});

it('reads Cloudflare\'s API answer and its plain list', function () {
    $api = json_encode(['result' => ['ipv4_cidrs' => ['173.245.48.0/20', '103.21.244.0/22'], 'ipv6_cidrs' => ['2400:cb00::/32']], 'success' => true]);

    expect(EdgeRanges::parse(TrustedEdge::Cloudflare, $api))->toBe(['103.21.244.0/22', '173.245.48.0/20', '2400:cb00::/32'])
        ->and(EdgeRanges::parse(TrustedEdge::Cloudflare, "173.245.48.0/20\n2400:cb00::/32\n"))->toBe(['173.245.48.0/20', '2400:cb00::/32']);
});

it('reads the CloudFront origin-facing ranges of ip-ranges.json', function () {
    $json = json_encode([
        'syncToken' => '1', 'createDate' => '2026-12-11-04-37-05',
        'prefixes' => [
            ['ip_prefix' => '13.32.0.0/15', 'service' => 'CLOUDFRONT'],
            ['ip_prefix' => '15.158.0.0/16', 'service' => 'CLOUDFRONT_ORIGIN_FACING'],
            ['ip_prefix' => '15.158.0.0/16', 'service' => 'CLOUDFRONT_ORIGIN_FACING'],
            'odd',
        ],
        'ipv6_prefixes' => [['ipv6_prefix' => '2600:9000:2000::/38', 'service' => 'CLOUDFRONT_ORIGIN_FACING']],
    ]);

    expect(EdgeRanges::parse(TrustedEdge::Aws, $json))->toBe(['15.158.0.0/16', '2600:9000:2000::/38']);
});

it('reads the AzureFrontDoor.Backend tag of the service tags file', function () {
    $json = json_encode(['changeNumber' => 430, 'values' => [
        ['name' => 'AzureFrontDoor.Frontend', 'properties' => ['addressPrefixes' => ['4.0.0.0/24']]],
        ['name' => 'AzureFrontDoor.Backend', 'properties' => ['addressPrefixes' => ['13.73.248.8/29', '2603:1000:4::600/123']]],
    ]]);

    expect(EdgeRanges::parse(TrustedEdge::Azure, $json))->toBe(['13.73.248.8/29', '2603:1000:4::600/123']);
});

it('refuses a file that is not the provider\'s, or a range it would never publish', function (TrustedEdge $edge, string $body, string $message) {
    expect(fn () => EdgeRanges::parse($edge, $body))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'nothing' => [TrustedEdge::Aws, '{}', 'No Amazon CloudFront range was found.'],
    'no Azure tag' => [TrustedEdge::Azure, '{"values":[]}', 'No Azure Front Door range was found.'],
    'empty' => [TrustedEdge::Cloudflare, '  ', 'No Cloudflare range was found.'],
    'not a range' => [TrustedEdge::Cloudflare, 'html', 'not a valid IP address or CIDR range'],
    'too wide' => [TrustedEdge::Cloudflare, '0.0.0.0/0', '"0.0.0.0/0" is wider than any Cloudflare range.'],
    'too wide v6' => [TrustedEdge::Cloudflare, '2000::/3', 'wider than any'],
    'Google' => [TrustedEdge::Google, '{}', 'Google publishes no list'],
]);

it('refuses more ranges than any provider has', function () {
    $lines = implode("\n", array_map(fn (int $i) => sprintf('10.%d.%d.0/24', intdiv($i, 256), $i % 256), range(0, EdgeRanges::MAX_RANGES)));

    EdgeRanges::parse(TrustedEdge::Cloudflare, $lines);
})->throws(InvalidArgumentException::class, 'More than 10000 Cloudflare ranges');

it('writes refreshed ranges that load() prefers', function () {
    $file = EdgeRanges::write(TrustedEdge::Cloudflare, ['198.41.128.0/17', '173.245.48.0/20'], '2026-12-12', 'https://api.cloudflare.com/client/v4/ips', $this->dir);
    $ranges = EdgeRanges::load(TrustedEdge::Cloudflare, $this->dir);

    expect($file)->toBe($this->dir.'/cloudflare.php')
        ->and(substr(sprintf('%o', fileperms($file)), -4))->toBe('0644')
        ->and($ranges->ranges)->toBe(['173.245.48.0/20', '198.41.128.0/17'])
        ->and($ranges->updated)->toBe('2026-12-12')
        ->and($ranges->refreshed)->toBeTrue()
        ->and(EdgeRanges::load(TrustedEdge::Aws, $this->dir)->refreshed)->toBeFalse()
        ->and(EdgeRanges::load(TrustedEdge::Aws, '')->refreshed)->toBeFalse()
        ->and(glob($this->dir.'/.edge-ranges-*'))->toBe([]);
});

it('falls back to the shipped ranges, and says why, when a refreshed file is broken', function (string $contents) {
    mkdir($this->dir);
    file_put_contents($this->dir.'/aws.php', $contents);

    $ranges = EdgeRanges::load(TrustedEdge::Aws, $this->dir);

    expect($ranges->refreshed)->toBeFalse()
        ->and($ranges->ranges)->toBe(EdgeRanges::load(TrustedEdge::Aws)->ranges)
        ->and($ranges->problem)->toContain($this->dir.'/aws.php could not be used (')
        ->and($ranges->problem)->toContain('the ranges Shieldon ships are used instead');
})->with([
    'not a list' => '<?php return 7;',
    'a bad range' => "<?php return ['updated' => 'x', 'source' => 'y', 'ranges' => ['nope']];",
    'no ranges' => "<?php return ['updated' => 'x', 'source' => 'y'];",
]);

it('keeps refreshed ranges as an array for a shared store, checked again as they are read', function () {
    $data = EdgeRanges::toArray(TrustedEdge::Cloudflare, ['198.41.128.0/17', '173.245.48.0/20'], '2026-12-12', 'https://api.cloudflare.com/client/v4/ips');
    $ranges = EdgeRanges::fromArray(TrustedEdge::Cloudflare, $data);

    expect($data)->toBe(['updated' => '2026-12-12', 'source' => 'https://api.cloudflare.com/client/v4/ips', 'ranges' => ['173.245.48.0/20', '198.41.128.0/17']])
        ->and($ranges->ranges)->toBe($data['ranges'])
        ->and($ranges->refreshed)->toBeTrue()
        ->and(EdgeRanges::shipped(TrustedEdge::Aws, 'why')->problem)->toBe('why')
        ->and(EdgeRanges::shipped(TrustedEdge::Aws))->toEqual(EdgeRanges::load(TrustedEdge::Aws));
});

it('keeps when an administrator edited the ranges', function () {
    $data = EdgeRanges::toArray(TrustedEdge::Cloudflare, ['173.245.48.0/20'], '2026-12-12', 'https://api.cloudflare.com/client/v4/ips', '2026-12-13');
    $ranges = EdgeRanges::fromArray(TrustedEdge::Cloudflare, $data);

    expect($data['edited'] ?? null)->toBe('2026-12-13')
        ->and($ranges->edited)->toBe('2026-12-13')
        ->and(EdgeRanges::fromArray(TrustedEdge::Cloudflare, [...$data, 'edited' => 7])->edited)->toBeNull()
        ->and(EdgeRanges::shipped(TrustedEdge::Cloudflare)->edited)->toBeNull();
});

it('takes a public range added by hand, in canonical form', function () {
    expect(EdgeRanges::manual(TrustedEdge::Cloudflare, ' 104.16.0.1/13 '))->toBe('104.16.0.0/13')
        ->and(EdgeRanges::manual(TrustedEdge::Aws, '2600:9000::1'))->toBe('2600:9000::1/128');
});

it('refuses a range added by hand that no edge connects from', function (string $range, string $message) {
    expect(fn () => EdgeRanges::manual(TrustedEdge::Cloudflare, $range))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'every address' => ['0.0.0.0/0', 'is wider than any Cloudflare range'],
    'too wide' => ['8.0.0.0/7', 'is wider than any Cloudflare range'],
    'private' => ['10.1.0.0/16', '"10.1.0.0/16" is a private or special-purpose range (10.0.0.0/8)'],
    'loopback' => ['::1', 'is a private or special-purpose range (::1/128)'],
    'covers a private range' => ['172.0.0.0/8', 'is a private or special-purpose range (172.16.0.0/12)'],
    'not a range' => ['nope', 'is not a valid IP address or CIDR range'],
]);

it('refuses an array that does not hold valid ranges', function (mixed $data) {
    EdgeRanges::fromArray(TrustedEdge::Cloudflare, $data);
})->throws(InvalidArgumentException::class)->with([
    'not an array' => false,
    'no date' => [['source' => 'y', 'ranges' => ['173.245.48.0/20']]],
    'no ranges' => [['updated' => 'x', 'source' => 'y', 'ranges' => []]],
]);

it('says when the ranges cannot be written', function () {
    file_put_contents($this->dir, 'a file, not a directory');

    try {
        EdgeRanges::write(TrustedEdge::Cloudflare, ['173.245.48.0/20'], 'x', 'y', $this->dir);
    } finally {
        unlink($this->dir);
    }
})->throws(RuntimeException::class, 'could not be created');

it('says when the file cannot be written', function () {
    mkdir($this->dir);
    mkdir($this->dir.'/cloudflare.php');

    try {
        EdgeRanges::write(TrustedEdge::Cloudflare, ['173.245.48.0/20'], 'x', 'y', $this->dir);
    } finally {
        rmdir($this->dir.'/cloudflare.php');
    }
})->throws(RuntimeException::class, 'cloudflare.php could not be written.');

it('reads the client from each edge\'s header, only from the edge\'s own ranges', function () {
    $cloudflare = VisitorFactory::forEdge(TrustedEdge::Cloudflare);
    $azure = VisitorFactory::forEdge(TrustedEdge::Azure);
    $frontDoor = explode('/', EdgeRanges::load(TrustedEdge::Azure)->ranges[0])[0];

    expect($cloudflare->clientIpFrom('173.245.48.1', ['cf-connecting-ip' => '8.8.8.8', 'x-forwarded-for' => '1.1.1.1']))->toBe('8.8.8.8')
        ->and($cloudflare->clientIpFrom('8.8.4.4', ['cf-connecting-ip' => '1.1.1.1']))->toBe('8.8.4.4')
        ->and($azure->clientIpFrom($frontDoor, ['x-azure-socketip' => '8.8.8.8', 'x-azure-clientip' => '1.1.1.1']))->toBe('8.8.8.8');
});

it('walks CloudFront and a load balancer of your own', function () {
    $aws = VisitorFactory::forEdge(TrustedEdge::Aws, proxies: ['10.0.0.0/16']);
    $cloudFront = EdgeRanges::load(TrustedEdge::Aws)->ranges[0];
    $edgeIp = explode('/', $cloudFront)[0];

    expect($aws->clientIpFrom('10.0.3.7', ['x-forwarded-for' => '6.6.6.6, 8.8.8.8, '.$edgeIp]))->toBe('8.8.8.8')
        ->and($aws->clientIpFrom($edgeIp, ['x-forwarded-for' => '6.6.6.6, 8.8.8.8']))->toBe('8.8.8.8');
});

it('skips the address Google\'s load balancer appends', function () {
    $google = VisitorFactory::forEdge(TrustedEdge::Google, new ProxyRanges(TrustedEdge::Google, ['35.191.0.0/16'], 'x', 'y'));

    expect($google->clientIpFrom('35.191.1.2', ['x-forwarded-for' => '6.6.6.6, 8.8.8.8, 34.120.0.9']))->toBe('8.8.8.8')
        ->and($google->clientIpFrom('35.191.1.2', ['x-forwarded-for' => '34.120.0.9']))->toBe('35.191.1.2')
        ->and($google->clientIpFrom('9.9.9.9', ['x-forwarded-for' => '8.8.8.8, 34.120.0.9']))->toBe('9.9.9.9');
});

it('skips the trailing entries only after a proxy that appends them', function () {
    $factory = new VisitorFactory(['10.0.0.0/8', '35.191.0.0/16'], 'X-Forwarded-For', 1, ['35.191.0.0/16']);
    $everyProxy = new VisitorFactory(['10.0.0.0/8'], 'X-Forwarded-For', 1);

    expect($factory->clientIpFrom('10.1.2.3', ['x-forwarded-for' => '6.6.6.6, 8.8.8.8, 34.1.1.1, 35.191.0.9']))->toBe('8.8.8.8')
        ->and($factory->clientIpFrom('10.1.2.3', ['x-forwarded-for' => '8.8.8.8']))->toBe('8.8.8.8')
        ->and($everyProxy->clientIpFrom('10.1.2.3', ['x-forwarded-for' => '8.8.8.8, 10.9.9.9']))->toBe('8.8.8.8');
});

it('refuses trailing hops out of range', function (int $hops) {
    new VisitorFactory([], 'X-Forwarded-For', $hops);
})->throws(InvalidArgumentException::class, 'between 0 and 10')->with([-1, 11]);
