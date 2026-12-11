<?php

declare(strict_types=1);

use Shieldon\Core\Edge\AwsWafIpSets;
use Shieldon\Core\Edge\AzureWafPolicy;
use Shieldon\Core\Edge\CloudflareIpList;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\GoogleAddressGroups;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Tests\Core\Fakes\FakeAwsWaf;
use Shieldon\Tests\Core\Fakes\FakeAzure;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Core\Fakes\FakeGoogleCloud;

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

it('builds AWS WAF from its settings', function () {
    $api = new FakeAwsWaf('CLOUDFRONT');

    $edges = EdgeProviders::fromSettings($api, [
        'aws_access_key_id' => FakeAwsWaf::KEY,
        'aws_secret_access_key' => FakeAwsWaf::SECRET,
        'aws_region' => 'us-east-1',
        'aws_scope' => 'cloudfront',
        'aws_ipv4_set_name' => 'shieldon-v4',
        'aws_ipv4_set_id' => FakeAwsWaf::V4_ID,
        'aws_ipv6_set_name' => ' ',
    ]);

    expect(array_keys($edges))->toBe(['aws'])
        ->and($edges['aws'])->toBeInstanceOf(AwsWafIpSets::class)
        ->and($edges['aws']->read()->count())->toBe(0)
        ->and($edges['aws']->normalize(new EdgeEntry('2001:db8::1')))->toBeNull();
});

it('builds Google Cloud Armor from a JSON key or the path of one', function () {
    $file = (string) tempnam(sys_get_temp_dir(), 'gsa');
    file_put_contents($file, FakeGoogleCloud::serviceAccountKey());

    try {
        $fromJson = EdgeProviders::fromSettings(new FakeGoogleCloud, ['google_credentials' => FakeGoogleCloud::serviceAccountKey(), 'google_ipv4_group' => 'shieldon-v4']);
        $fromFile = EdgeProviders::fromSettings(new FakeGoogleCloud, ['google_credentials' => $file, 'google_ipv6_group' => 'shieldon-v6', 'google_project_id' => 'acme-prod', 'google_location' => 'global']);
    } finally {
        unlink($file);
    }

    expect($fromJson['google'])->toBeInstanceOf(GoogleAddressGroups::class)
        ->and($fromJson['google']->read()->count())->toBe(0)
        ->and($fromFile['google']->read()->count())->toBe(0);
});

it('builds Azure WAF from its settings', function () {
    $settings = [
        'azure_tenant_id' => FakeAzure::TENANT,
        'azure_client_id' => FakeAzure::CLIENT,
        'azure_client_secret' => FakeAzure::SECRET,
        'azure_subscription_id' => FakeAzure::SUBSCRIPTION,
        'azure_resource_group' => 'rg-web',
    ];

    $frontDoor = EdgeProviders::fromSettings(new FakeAzure, $settings + ['azure_policy_name' => 'ShieldonPolicy', 'azure_ipv6' => true, 'azure_match_variable' => 'RemoteAddr', 'azure_max_rules' => 20]);
    $gateway = EdgeProviders::fromSettings(new FakeAzure(frontDoor: false), $settings + [
        'azure_policy_name' => 'shieldon-policy',
        'azure_policy_type' => 'Application_Gateway',
        'azure_rule_prefix' => 'Bans',
        'azure_first_priority' => '50',
        'azure_max_rules' => '5',
        'azure_values_per_rule' => 600,
    ]);

    expect($frontDoor['azure'])->toBeInstanceOf(AzureWafPolicy::class)
        ->and($frontDoor['azure']->read()->count())->toBe(0)
        ->and($frontDoor['azure']->normalize(new EdgeEntry('2001:db8::1')))->not->toBeNull()
        ->and($frontDoor['azure']->batchSize())->toBe(12_000)
        ->and($gateway['azure']->read()->count())->toBe(0)
        ->and($gateway['azure']->batchSize())->toBe(3000);
});

it('leaves out and reports a cloud provider whose settings are incomplete or malformed', function (array $settings, string $name, string $key) {
    $reported = [];
    $secrets = [FakeAwsWaf::SECRET, FakeAzure::SECRET, 'PRIVATE KEY'];

    $edges = EdgeProviders::fromSettings(new FakeCloudflare, $settings, function (Throwable $e, string $provider) use (&$reported) {
        $reported[] = [$e instanceof InvalidEdgeSetting ? $e->key : null, $provider, $e->getMessage()];
    });

    expect($edges)->toBe([])
        ->and($reported)->toHaveCount(1)
        ->and($reported[0][0])->toBe($key)
        ->and($reported[0][1])->toBe($name);

    foreach ($secrets as $secret) {
        expect($reported[0][2])->not->toContain($secret);
    }
})->with([
    'aws without secret' => [['aws_access_key_id' => FakeAwsWaf::KEY, 'aws_region' => 'us-east-1'], 'aws', 'aws_secret_access_key'],
    'aws bad scope' => [['aws_access_key_id' => FakeAwsWaf::KEY, 'aws_secret_access_key' => FakeAwsWaf::SECRET, 'aws_region' => 'us-east-1', 'aws_scope' => 'global'], 'aws', 'aws_scope'],
    'aws without set' => [['aws_access_key_id' => FakeAwsWaf::KEY, 'aws_secret_access_key' => FakeAwsWaf::SECRET, 'aws_region' => 'us-east-1'], 'aws', 'aws_ipv4_set_name'],
    'google without key' => [['google_ipv4_group' => 'shieldon-v4'], 'google', 'google_credentials'],
    'google missing file' => [['google_credentials' => '/nonexistent/key.json', 'google_ipv4_group' => 'shieldon-v4'], 'google', 'google_credentials'],
    'azure without secret' => [['azure_tenant_id' => FakeAzure::TENANT, 'azure_client_id' => FakeAzure::CLIENT], 'azure', 'azure_client_secret'],
    'azure bad type' => [[
        'azure_tenant_id' => FakeAzure::TENANT, 'azure_client_id' => FakeAzure::CLIENT, 'azure_client_secret' => FakeAzure::SECRET,
        'azure_subscription_id' => FakeAzure::SUBSCRIPTION, 'azure_resource_group' => 'rg', 'azure_policy_name' => 'p', 'azure_policy_type' => 'cdn',
    ], 'azure', 'azure_policy_type'],
    'azure bad variable' => [[
        'azure_tenant_id' => FakeAzure::TENANT, 'azure_client_id' => FakeAzure::CLIENT, 'azure_client_secret' => FakeAzure::SECRET,
        'azure_subscription_id' => FakeAzure::SUBSCRIPTION, 'azure_resource_group' => 'rg', 'azure_policy_name' => 'p', 'azure_match_variable' => 'XFF',
    ], 'azure', 'azure_match_variable'],
    'azure bad number' => [[
        'azure_tenant_id' => FakeAzure::TENANT, 'azure_client_id' => FakeAzure::CLIENT, 'azure_client_secret' => FakeAzure::SECRET,
        'azure_subscription_id' => FakeAzure::SUBSCRIPTION, 'azure_resource_group' => 'rg', 'azure_policy_name' => 'p', 'azure_max_rules' => 'ten',
    ], 'azure', 'azure_max_rules'],
]);
