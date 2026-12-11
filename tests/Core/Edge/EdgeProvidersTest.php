<?php

declare(strict_types=1);

use Shieldon\Core\Edge\CloudflareIpList;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;

it('builds Cloudflare from its three settings', function () {
    $edges = EdgeProviders::fromSettings(new FakeCloudflare, [
        'cloudflare_api_token' => ' '.FakeCloudflare::TOKEN.' ',
        'cloudflare_account_id' => FakeCloudflare::ACCOUNT,
        'cloudflare_list_id' => FakeCloudflare::LIST,
        'slack_webhook_url' => 'ignored',
    ]);

    expect(array_keys($edges))->toBe(['cloudflare'])
        ->and($edges['cloudflare'])->toBeInstanceOf(CloudflareIpList::class)
        ->and($edges['cloudflare']->read()->count())->toBe(0);
});

it('leaves out a provider without settings, quietly', function () {
    $reported = [];

    $edges = EdgeProviders::fromSettings(new FakeCloudflare, ['cloudflare_api_token' => '', 'cloudflare_list_id' => null, 'cloudflare_account_id' => 42], function () use (&$reported) {
        $reported[] = true;
    });

    expect($edges)->toBe([])->and($reported)->toBe([]);
});

it('leaves out and reports a provider whose settings are incomplete or malformed', function (array $settings, string $key) {
    $reported = [];

    $edges = EdgeProviders::fromSettings(new FakeCloudflare, $settings, function (Throwable $e, string $name) use (&$reported) {
        $reported[] = [$e instanceof InvalidEdgeSetting ? $e->key : null, $name, $e->getMessage()];
    });

    expect($edges)->toBe([])
        ->and($reported)->toHaveCount(1)
        ->and($reported[0][0])->toBe($key)
        ->and($reported[0][1])->toBe('cloudflare')
        ->and($reported[0][2])->not->toContain(FakeCloudflare::TOKEN);
})->with([
    'no list' => [['cloudflare_api_token' => FakeCloudflare::TOKEN, 'cloudflare_account_id' => FakeCloudflare::ACCOUNT], 'cloudflare_list_id'],
    'no token' => [['cloudflare_account_id' => FakeCloudflare::ACCOUNT, 'cloudflare_list_id' => FakeCloudflare::LIST], 'cloudflare_api_token'],
    'bad account' => [['cloudflare_api_token' => FakeCloudflare::TOKEN, 'cloudflare_account_id' => 'acme', 'cloudflare_list_id' => FakeCloudflare::LIST], 'cloudflare_account_id'],
]);

it('builds providers of your own, keeping the ones that work', function () {
    $log = tempnam(sys_get_temp_dir(), 'edge');
    $previous = ini_set('error_log', $log);

    try {
        $edges = EdgeProviders::build([
            'broken' => fn () => throw new InvalidEdgeSetting('The broken edge needs a key.', 'broken_key'),
            'cloudflare' => fn () => new CloudflareIpList(new FakeCloudflare, FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, FakeCloudflare::TOKEN),
        ]);
    } finally {
        ini_set('error_log', (string) $previous);
    }

    $written = (string) file_get_contents($log);
    unlink($log);

    expect(array_keys($edges))->toBe(['cloudflare'])
        ->and($written)->toContain('Shieldon could not set up the edge provider "broken": The broken edge needs a key.');
});
