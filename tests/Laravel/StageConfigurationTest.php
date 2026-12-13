<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Dns\CachedResolver;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\MultiSessionFilter;
use Shieldon\Core\Inspection\Filters\RefererFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Tests\Core\Fakes\FakeResolver;
use Shieldon\Tests\Laravel\Fixtures\DenyEveryone;
use Shieldon\Tests\Laravel\TestCase;

beforeEach(function () {
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    // These tests tell the stages apart by the reason they give.
    config()->set('shieldon.pages.show_reason', true);
});

it('enables the rules and the frequency filter by default', function () {
    expect(config('shieldon.stages'))->toBe([
        IpRule::class,
        RuleListRule::class,
        TrustedBotRule::class,
        HoneypotRule::class,
        ProbeRule::class,
        UserAgentRule::class,
        HeaderRule::class,
        FrequencyFilter::class,
    ]);

    $this->get('/page')->assertOk();
});

it('builds every built-in stage from the default config', function (string $class) {
    expect(app($class))->toBeInstanceOf($class)->toBeInstanceOf(Stage::class);
})->with([
    IpRule::class, RuleListRule::class, TrustedBotRule::class, HoneypotRule::class, ProbeRule::class, UserAgentRule::class, HeaderRule::class, RdnsRule::class,
    FrequencyFilter::class, CookieFilter::class, RefererFilter::class, MultiSessionFilter::class, SessionLimitFilter::class,
]);

it('denies IPs on the configured deny list', function () {
    config()->set('shieldon.rules.ip.deny', ['127.0.0.0/8']);

    $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'deny', 'reason' => 'ip_denied']);
});

it('lets the allow list skip later stages', function () {
    config()->set('shieldon.rules.ip.allow', ['127.0.0.1']);
    config()->set('shieldon.stages', [IpRule::class, DenyEveryone::class]);

    $this->get('/page')->assertOk();
});

it('takes the client IP from the request, so TrustProxies decides', function () {
    config()->set('shieldon.rules.ip.deny', ['198.51.100.7']);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/page')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7'])
        ->get('/page')->assertOk();
});

it('denies user agents on the default deny list', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; AhrefsBot/7.0)')
        ->getJson('/page')->assertForbidden()->assertJson(['reason' => 'user_agent_denied']);
});

it('denies headers on the configured deny list', function () {
    config()->set('shieldon.rules.header', ['deny' => ['X-Scanner' => ['sqlmap']], 'require' => ['Accept']]);

    $this->withHeaders(['X-Scanner' => 'sqlmap/1.8', 'Accept' => '*/*'])
        ->getJson('/page')->assertForbidden()->assertJson(['reason' => 'header_denied']);
});

it('trusts crawlers verified by DNS', function () {
    app()->instance(HostnameResolver::class, new FakeResolver(
        ['127.0.0.1' => 'crawl-127-0-0-1.googlebot.com'],
        ['crawl-127-0-0-1.googlebot.com' => ['127.0.0.1']],
    ));
    config()->set('shieldon.stages', [TrustedBotRule::class, DenyEveryone::class]);

    $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/page')->assertOk();
});

it('denies crawler impostors', function () {
    app()->instance(HostnameResolver::class, new FakeResolver);

    $this->withHeader('User-Agent', 'Googlebot/2.1')
        ->getJson('/page')->assertForbidden()->assertJson(['reason' => 'fake_trusted_bot']);
});

it('rations DNS lookups for clients claiming to be crawlers', function () {
    $resolver = new FakeResolver;
    app()->instance(HostnameResolver::class, $resolver);
    config()->set('shieldon.rules.trusted_bots.lookups_per_client', 2);
    config()->set('shieldon.stages', [TrustedBotRule::class]);

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::'.$i])
            ->withHeader('User-Agent', 'Googlebot/2.1')->get('/page');
    }

    expect($resolver->lookups)->toHaveCount(2);
});

/**
 * Serve one request from a freshly booted application, as PHP-FPM does,
 * sharing only the file cache in $cachePath with earlier requests.
 *
 * @param  array<string, mixed>  $config
 */
function requestFromFreshApp(TestCase $test, string $cachePath, array $config, array $server, array $headers = [], ?HostnameResolver $resolver = null): TestResponse
{
    (fn () => $this->refreshApplication())->call($test);

    config()->set('cache.default', 'file');
    config()->set('cache.stores.file.path', $cachePath);

    foreach ($config as $key => $value) {
        config()->set($key, $value);
    }

    if ($resolver !== null) {
        app()->instance(HostnameResolver::class, $resolver);
    }

    // The fresh application has a fresh in-memory database.
    (require __DIR__.'/../../database/migrations/2026_12_11_000000_create_shieldon_tables.php')->up();
    (require __DIR__.'/../../database/migrations/2026_12_12_000005_create_shieldon_components_table.php')->up();

    Route::middleware('shieldon')->get('/page', fn () => 'page');

    return $test->withServerVariables($server)->withHeaders($headers)->getJson('/page');
}

it('keeps the trusted bot lookup budget across PHP-FPM requests', function () {
    $resolver = new FakeResolver;
    $cachePath = sys_get_temp_dir().'/shieldon-fpm-'.uniqid();
    $this->freezeTime();

    try {
        for ($i = 1; $i <= 6; $i++) {
            requestFromFreshApp($this, $cachePath, [
                'shieldon.stages' => [TrustedBotRule::class],
                'shieldon.rules.trusted_bots.lookups_per_client' => 2,
            ], ['REMOTE_ADDR' => '2001:db8:1:2::'.$i], ['User-Agent' => 'Googlebot/2.1'], $resolver);
        }
    } finally {
        (new Filesystem)->deleteDirectory($cachePath);
    }

    expect(array_filter($resolver->lookups, fn (string $lookup): bool => str_starts_with($lookup, 'ptr ')))
        ->toHaveCount(2);
});

it('counts the frequency limit across PHP-FPM requests', function () {
    $cachePath = sys_get_temp_dir().'/shieldon-fpm-'.uniqid();
    $this->freezeTime();
    $config = ['shieldon.filters.frequency' => ['per_second' => 2, 'per_minute' => null], 'shieldon.pages.show_reason' => true];
    $server = ['REMOTE_ADDR' => '192.0.2.10'];

    try {
        requestFromFreshApp($this, $cachePath, $config, $server)->assertOk();
        requestFromFreshApp($this, $cachePath, $config, $server)->assertOk();
        requestFromFreshApp($this, $cachePath, $config, $server)
            ->assertForbidden()->assertJson(['reason' => 'secondly_limit']);
    } finally {
        (new Filesystem)->deleteDirectory($cachePath);
    }
});

it('adds custom trusted bots from the config', function () {
    config()->set('shieldon.rules.trusted_bots', [
        'defaults' => false,
        'bots' => ['example' => ['user_agents' => ['ExampleBot'], 'domains' => ['crawler.example.org']]],
    ]);
    app()->instance(HostnameResolver::class, new FakeResolver);

    $this->withHeader('User-Agent', 'ExampleBot/1.0')->get('/page')->assertForbidden();
    $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/page')->assertOk();
});

it('challenges a client over the frequency limit until the window passes, without temporary bans', function () {
    $this->freezeTime();
    config()->set('shieldon.bans.temporary_seconds', null);
    config()->set('shieldon.filters.frequency', ['per_second' => 2, 'per_minute' => null]);

    $this->get('/page')->assertOk();
    $this->get('/page')->assertOk();
    $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'challenge', 'reason' => 'secondly_limit']);

    $this->travel(1)->seconds();

    $this->get('/page')->assertOk();
});

it('queues visitors over the online limit', function () {
    config()->set('shieldon.stages', [SessionLimitFilter::class]);
    config()->set('shieldon.filters.session_limit.limit', 1);

    $this->get('/page')->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])
        ->getJson('/page')->assertServiceUnavailable()->assertJson(['action' => 'queue']);
});

it('fails loudly on invalid stage options', function (string $key, mixed $value, string $message) {
    config()->set($key, $value);

    expect(fn () => $this->withoutExceptionHandling()->get('/page'))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'malformed IP' => ['shieldon.rules.ip.deny', ['10.0.0.300'], '"10.0.0.300" is not a valid IP address or CIDR range.'],
    'IP list as string' => ['shieldon.rules.ip.allow', '10.0.0.1', 'shieldon.rules.ip.allow must be a list of strings.'],
    'bool as garbage' => ['shieldon.rules.ip.deny_all', 'maybe', 'shieldon.rules.ip.deny_all must be true or false.'],
    'limit as text' => ['shieldon.filters.frequency.per_second', 'five', 'shieldon.filters.frequency.per_second must be an integer or null.'],
    'zero limit' => ['shieldon.filters.frequency.per_day', 0, 'shieldon.filters.frequency.per_day must be at least 1, 0 given.'],
    'section as string' => ['shieldon.rules.user_agent', 'curl', 'shieldon.rules.user_agent must be an array.'],
    'IPv6 prefix' => ['shieldon.ipv6_prefix', 200, 'An IPv6 prefix must be between 1 and 128, 200 given.'],
    'bot without domains' => ['shieldon.rules.trusted_bots.bots', ['x' => ['user_agents' => ['x']]], 'Trusted bot "x" needs at least one user agent and one domain.'],
    'header map' => ['shieldon.rules.header.deny', ['Via' => 5], 'shieldon.rules.header.deny.Via must be a list of strings.'],
    'IPv6 prefix as text' => ['shieldon.ipv6_prefix', 'wide', 'shieldon.ipv6_prefix must be an integer or null.'],
    'bot lookup budget' => ['shieldon.rules.trusted_bots.lookups_per_client', 0, 'Trusted bot lookup limits must be at least 1.'],
    'bots as a list' => ['shieldon.rules.trusted_bots.bots', [['user_agents' => ['x'], 'domains' => ['x.example']]], 'shieldon.rules.trusted_bots.bots must map bot names to arrays.'],
    'bot as a string' => ['shieldon.rules.trusted_bots.bots', ['x' => 'x.example'], 'shieldon.rules.trusted_bots.bots must map bot names to arrays.'],
    'header names as a list' => ['shieldon.rules.header.deny', ['sqlmap'], 'shieldon.rules.header.deny must map header names to fragments.'],
]);

it('accepts a single header fragment as a string', function () {
    config()->set('shieldon.rules.header.deny', ['X-Scanner' => 'sqlmap']);

    $this->withHeader('X-Scanner', 'sqlmap/1.8')->get('/page')->assertForbidden();
});

it('accepts boolean and integer options from environment strings', function () {
    config()->set('shieldon.rules.ip.deny_all', 'true');
    config()->set('shieldon.filters.frequency.per_second', '100');
    config()->set('shieldon.ipv6_prefix', '48');

    $this->get('/page')->assertForbidden();
});

it('caches DNS lookups in the configured cache store', function () {
    expect(app(HostnameResolver::class))->toBeInstanceOf(CachedResolver::class);
});

it('rejects an invalid DNS cache configuration', function (string $key, mixed $value) {
    config()->set($key, $value);

    app(HostnameResolver::class);
})->throws(InvalidArgumentException::class)->with([
    ['shieldon.dns.cache_ttl', 0],
    ['shieldon.dns.negative_cache_ttl', 0],
    ['shieldon.dns.cache_store', 5],
]);

it('follows the application clock', function () {
    $this->travelTo(new DateTimeImmutable('2030-01-02 03:04:05 UTC'));

    expect(app(Clock::class)->now()->getTimestamp())->toBe(1893553445);
});

it('renders the cookie script component with the configured cookie', function () {
    config()->set('shieldon.filters.cookie.name', 'js_ok');

    expect(Blade::render('<x-shieldon::cookie-script />'))->toContain('document.cookie="js_ok=1;')
        ->and(Blade::render('<x-shieldon::cookie-script nonce="abc" />'))->toStartWith('<script nonce="abc">');
});

it('passes visitors that run the cookie script', function () {
    config()->set('shieldon.stages', [CookieFilter::class]);
    config()->set('shieldon.filters.cookie.limit', 1);

    // Browsers send the cookie in the raw header, which EncryptCookies leaves alone.
    $this->get('/page')->assertOk();
    $this->call('GET', '/page', server: ['HTTP_COOKIE' => 'ssjd=1'])->assertOk();
    $this->call('GET', '/page', server: ['HTTP_COOKIE' => 'ssjd=1'])->assertOk();
    $this->get('/page')->assertForbidden();
});
