<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Contracts\HostnameResolver;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Firewall;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Honeypot\TrapRoutes;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Tests\Core\Fakes\FakeResolver;
use Shieldon\Tests\Laravel\Fixtures\CountingStage;

const HONEYPOT_TRAP = '/checkout/paypal/capture/b81d04f6a2';

/** A visitor from the internet; an internal address is never banned. */
const HONEYPOT_CLIENT = '203.0.113.50';

function honeypotTraps(string ...$paths): TrapSet
{
    return new TrapSet(
        array_map(static fn (string $path): Trap => new Trap($path, 'paypal', 'checkoutPaypalCapture'), $paths === [] ? [HONEYPOT_TRAP, '/api/v2/orders/482107/refund'] : $paths),
        new DateTimeImmutable('2026-12-13T08:00:00Z'),
    );
}

/**
 * Write the trap file and route its traps, as the provider does at boot.
 */
function plantTraps(TrapSet $traps): void
{
    (new TrapFile(config('shieldon.honeypot.file')))->write($traps);
    app(TrapRoutes::class)->register($traps);
    app('router')->getRoutes()->refreshNameLookups();
}

function freshHoneypot(): void
{
    foreach ([Settings::class, PipelineLayout::class, InspectionPipeline::class, Firewall::class, HoneypotRule::class] as $class) {
        app()->forgetInstance($class);
    }
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/shieldon-honeypot-'.bin2hex(random_bytes(6));
    mkdir($this->directory);
    config()->set('shieldon.honeypot.file', $this->directory.'/shieldon-honeypot.json');
    config()->set('shieldon.pages.show_reason', true);
    config()->set('cache.default', 'array');
    app()->forgetInstance(TrapFile::class);
    Route::middleware('shieldon')->get('/page', fn () => 'page');
});

afterEach(function () {
    foreach (array_diff(scandir($this->directory) ?: [], ['.', '..']) as $name) {
        unlink($this->directory.'/'.$name);
    }

    rmdir($this->directory);
});

describe('a request for a trap', function () {
    beforeEach(function () {
        plantTraps(honeypotTraps());
        $this->withServerVariables(['REMOTE_ADDR' => HONEYPOT_CLIENT]);
    });

    it('is denied, and the address banned for a day, whatever the method', function (string $method) {
        Event::fake([IpBanned::class]);

        $this->json($method, HONEYPOT_TRAP)->assertForbidden()->assertJson(['action' => 'deny', 'reason' => 'honeypot']);

        $rule = app(RuleRepository::class)->find(HONEYPOT_CLIENT);

        expect($rule?->type)->toBe(RuleType::Deny)
            ->and($rule?->reason)->toBe(Reason::Honeypot)
            ->and($rule?->secondsLeft(new DateTimeImmutable))->toBeGreaterThan(86390)->toBeLessThanOrEqual(86400);

        Event::assertDispatched(IpBanned::class, static fn (IpBanned $event): bool => ! $event->manual && $event->rule->reason === Reason::Honeypot);

        // Every page from then on, as the stored ban says.
        freshHoneypot();
        $this->getJson('/page')->assertForbidden()->assertJson(['action' => 'deny', 'reason' => 'honeypot']);
    })->with(['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS', 'TRACE', 'PROPFIND', 'MKCOL']);

    it('is caught with a trailing slash, an encoded letter or a query string', function (string $uri) {
        $this->getJson($uri)->assertForbidden()->assertJson(['reason' => 'honeypot']);
    })->with([
        HONEYPOT_TRAP.'/',
        '/checkout/%70aypal/capture/b81d04f6a2',
        HONEYPOT_TRAP.'?utm=1',
    ]);

    it('tells the visitor when the ban ends, and bans for good when set so', function () {
        $this->get(HONEYPOT_TRAP)->assertForbidden()->assertHeader('Retry-After', '86400');

        app(RuleRepository::class)->delete(HONEYPOT_CLIENT);
        config()->set('shieldon.honeypot.ban_seconds', 0);
        freshHoneypot();

        $this->get(HONEYPOT_TRAP)->assertForbidden()->assertHeaderMissing('Retry-After');

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT)?->expiresAt)->toBeNull();
    });

    it('is not found for an allowed address, which is not banned', function () {
        config()->set('shieldon.rules.ip.allow', [HONEYPOT_CLIENT]);

        $this->get(HONEYPOT_TRAP)->assertNotFound();

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT))->toBeNull();
    });

    it('bans a client claiming to be a crawler for a day when nothing checks the claim', function (Closure $unchecked) {
        $unchecked();
        freshHoneypot();
        app()->instance(HostnameResolver::class, new FakeResolver);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');

        $this->getJson(HONEYPOT_TRAP)->assertForbidden()->assertJson(['reason' => 'honeypot']);

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT)?->secondsLeft(new DateTimeImmutable))->toBeGreaterThan(86390);
    })->with([
        'impostors let through' => fn () => config()->set('shieldon.rules.trusted_bots.deny_impostors', false),
        'the crawlers\' stage off' => fn () => app(SettingsRepository::class)->put(['pipeline.disabled' => ['trusted_bots']]),
        'the crawlers\' stage below the honeypot' => fn () => app(SettingsRepository::class)->put(['pipeline.order' => [
            'ip', 'rule_list', 'honeypot', 'trusted_bots', 'probes', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit',
        ]]),
    ]);

    it('bans a client claiming to be a crawler for 10 minutes when the crawlers\' stage checks claims', function () {
        // It reaches the honeypot unverified only when the lookup budget is spent or DNS failed.
        $verdict = app(HoneypotRule::class)->inspect(new Visitor(HONEYPOT_CLIENT, 'Mozilla/5.0 (compatible; Googlebot/2.1)', path: HONEYPOT_TRAP));

        expect($verdict?->ban?->seconds)->toBe(HoneypotRule::CLAIMED_CRAWLER_SECONDS);
    });

    it('denies, but bans nobody, for what a browser fetched for another site', function () {
        $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'image', 'Sec-Fetch-Mode' => 'no-cors'])
            ->get(HONEYPOT_TRAP)
            ->assertForbidden();

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT))->toBeNull();

        // The site's own script asking is banned.
        $this->withHeaders(['Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors'])->getJson(HONEYPOT_TRAP)->assertForbidden();

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT)?->reason)->toBe(Reason::Honeypot);
    });

    it('bans what a browser fetched for another site once honeypot.ban_cross_site is on', function () {
        app(SettingsRepository::class)->put(['honeypot.ban_cross_site' => true]);
        freshHoneypot();

        $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'image', 'Sec-Fetch-Mode' => 'no-cors'])
            ->get(HONEYPOT_TRAP)
            ->assertForbidden();

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT)?->reason)->toBe(Reason::Honeypot);
    });

    it('denies, but never bans, an internal address, such as a proxy not trusted yet', function () {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])->get(HONEYPOT_TRAP)->assertForbidden();

        expect(app(RuleRepository::class)->count())->toBe(0);
    });

    it('is a 404 in another letter case where the middleware runs only on matched routes', function () {
        $this->get(strtoupper(HONEYPOT_TRAP))->assertNotFound();

        expect(app(RuleRepository::class)->find(HONEYPOT_CLIENT))->toBeNull();
    });

    it('is tried on the Rule components page without a ban stored', function () {
        config()->set('hashing.bcrypt.rounds', 4);
        app(Accounts::class)->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
        $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])->assertOk();

        $response = $this->postJson('/shieldon/api/components/trial', ['ip' => '198.51.100.9', 'path' => HONEYPOT_TRAP])->assertOk();

        expect($response->json('stage'))->toBe('honeypot')
            ->and($response->json('verdict'))->toBe(['action' => 'deny', 'reason' => 'honeypot', 'detail' => HONEYPOT_TRAP, 'ban' => ['seconds' => 86400, 'after' => 1, 'within' => null]])
            ->and(app(RuleRepository::class)->count())->toBe(0);

        // An internal address, which the Firewall never bans: no ban said either.
        $this->postJson('/shieldon/api/components/trial', ['ip' => '10.0.0.7', 'path' => HONEYPOT_TRAP])
            ->assertOk()
            ->assertJsonPath('verdict.ban', null)
            ->assertJsonPath('stage', 'honeypot');
    });

    it('is not found while the stage is switched off', function () {
        app(SettingsRepository::class)->put(['pipeline.disabled' => ['honeypot']]);
        freshHoneypot();

        $this->get(HONEYPOT_TRAP)->assertNotFound();
        $this->get('/page')->assertOk();
    });

    it('is inspected once where the middleware also runs on every request', function () {
        $count = new CountingStage;
        app()->instance($count::class, $count);
        config()->set('shieldon.stages', [$count::class]);
        freshHoneypot();
        app(Kernel::class)->pushMiddleware(FirewallMiddleware::class);

        $this->get(HONEYPOT_TRAP)->assertNotFound();

        expect($count->seen)->toBe(1);
    });
});

it('routes nothing and catches nothing without a trap file', function () {
    $this->get(HONEYPOT_TRAP)->assertNotFound();

    expect(app(TrapRoutes::class)->registered())->toBe([]);
});

it('routes each trap of the file when the app boots, unless the routes are cached', function () {
    $file = $this->directory.'/shieldon-honeypot.json';
    (new TrapFile($file))->write(honeypotTraps());
    $_SERVER['SHIELDON_HONEYPOT_FILE'] = $_ENV['SHIELDON_HONEYPOT_FILE'] = $file;

    try {
        $app = $this->createApplication();
        $routes = $app->make(TrapRoutes::class);

        expect($routes->registered())->toBe([HONEYPOT_TRAP, '/api/v2/orders/482107/refund'])
            ->and(TrapRoutes::sameTraps($routes->registered(), honeypotTraps()))->toBeTrue()
            ->and(TrapRoutes::sameTraps($routes->registered(), honeypotTraps(HONEYPOT_TRAP)))->toBeFalse()
            ->and($route = $app->make('router')->getRoutes()->match(Request::create(HONEYPOT_TRAP, 'PROPFIND')))->not->toBeNull()
            ->and($route->methods())->toBe(TrapRoutes::METHODS)
            // No name, so Ziggy's @routes never prints a trap into a page.
            ->and($route->getName())->toBeNull()
            ->and($route->gatherMiddleware())->toBe([FirewallMiddleware::class]);

        // A broken file routes nothing, and the app still boots.
        file_put_contents($file, '{');

        expect($this->createApplication()->make(TrapRoutes::class)->registered())->toBe([]);

        // So does a setting without a path.
        $_SERVER['SHIELDON_HONEYPOT_FILE'] = $_ENV['SHIELDON_HONEYPOT_FILE'] = '';

        expect($this->createApplication()->make(TrapRoutes::class)->registered())->toBe([]);
    } finally {
        unset($_SERVER['SHIELDON_HONEYPOT_FILE'], $_ENV['SHIELDON_HONEYPOT_FILE']);
    }
});

describe('shieldon:honeypot', function () {
    it('generates the trap file around the configured keywords', function () {
        config()->set('shieldon.honeypot.count', 6);
        config()->set('shieldon.honeypot.keywords', ['paypal', 'invoice']);

        $this->artisan('shieldon:honeypot generate')
            ->expectsOutputToContain('Wrote 6 traps to '.config('shieldon.honeypot.file'))
            ->expectsOutputToContain('Rebuild the front end')
            ->assertSuccessful();

        $traps = app(TrapFile::class)->load();

        expect($traps?->traps)->toHaveCount(6)
            ->and(array_unique(array_map(static fn (Trap $trap): string => $trap->family, $traps->traps)))->toEqualCanonicalizing(['paypal', 'invoice']);
    });

    it('takes the count and the keywords from its options', function () {
        $this->artisan('shieldon:honeypot generate --count=3 --keyword=Wallet --keyword=refund')->assertSuccessful();

        $traps = app(TrapFile::class)->load();

        expect($traps?->traps)->toHaveCount(3)
            ->and(array_diff(array_map(static fn (Trap $trap): string => $trap->family, $traps->traps), ['wallet', 'refund']))->toBe([]);
    });

    it('keeps the file that exists unless forced, which rotates the traps', function () {
        $this->artisan('shieldon:honeypot generate --count=4')->assertSuccessful();
        $first = app(TrapFile::class)->load();

        $this->artisan('shieldon:honeypot generate')->expectsOutputToContain('Run with --force')->assertFailed();

        expect(app(TrapFile::class)->load())->toBe($first);

        $this->artisan('shieldon:honeypot generate --force --count=4')->assertSuccessful();

        expect(app(TrapFile::class)->load()?->traps)->not->toEqual($first?->traps);
    });

    it('never makes a path the app, the panel or the challenge answers', function () {
        Route::any('/checkout/paypal/capture/{token}', fn () => 'paypal');
        Route::get('/api/{version}/payments/paypal/webhook/{id}', fn () => 'webhook');
        // A catch-all answers everything; the trap's own route comes first.
        Route::get('/{any}', fn () => 'spa')->where('any', '.*');
        Route::fallback(fn () => 'fallback');
        app('router')->getRoutes()->refreshNameLookups();

        $this->artisan('shieldon:honeypot generate --count=40 --keyword=paypal')->assertSuccessful();

        foreach (app(TrapFile::class)->load()->traps ?? [] as $trap) {
            expect($trap->path)->not->toStartWith('/checkout/paypal/capture/')
                ->and($trap->path)->not->toMatch('#^/api/[^/]+/payments/paypal/webhook/#')
                ->and(app(TrapRoutes::class)->taken($trap->path))->toBe([]);
        }

        expect(app(TrapRoutes::class)->taken('/checkout/paypal/capture/abc'))->toBe(['route /checkout/paypal/capture/{token}'])
            ->and(app(TrapRoutes::class)->taken('/shieldon/api/rules'))->toContain('the panel')
            ->and(app(TrapRoutes::class)->taken('/Shieldon/Challenge/x'))->toBe(['the panel', 'the challenge form'])
            ->and(app(TrapRoutes::class)->taken('/nothing/here'))->toBe([]);
    });

    it('does not reserve the panel\'s path while the panel is off', function () {
        config()->set('shieldon.panel.enabled', false);

        expect(app(TrapRoutes::class)->taken('/shieldon/anything'))->toBe([]);
    });

    it('refuses a count or a keyword that does not fit', function (string $options, string $says) {
        $this->artisan('shieldon:honeypot generate '.$options)->expectsOutputToContain($says)->assertFailed();

        expect(app(TrapFile::class)->exists())->toBeFalse();
    })->with([
        'not a number' => ['--count=many', '--count must be a whole number'],
        'too many' => ['--count=500', 'between 1 and 100 traps'],
        'a bad keyword' => ['--keyword=pay/pal', 'is not a keyword'],
    ]);

    it('says when it cannot write the file', function () {
        config()->set('shieldon.honeypot.file', $this->directory.'/missing/shieldon-honeypot.json');
        app()->forgetInstance(TrapFile::class);

        $this->artisan('shieldon:honeypot generate')->expectsOutputToContain('Cannot write the trap file')->assertFailed();
    });

    it('prints the paths as JSON, for a build without Vite', function () {
        (new TrapFile(config('shieldon.honeypot.file')))->write(honeypotTraps());

        $this->artisan('shieldon:honeypot list --json')
            ->expectsOutput('["'.HONEYPOT_TRAP.'","/api/v2/orders/482107/refund"]')
            ->assertSuccessful();
    });

    it('makes traps around the same keywords by default as the generator', function () {
        // config/shieldon.php lists them for the reader to edit; they must not drift apart.
        expect(config('shieldon.honeypot.keywords'))->toBe(TrapGenerator::KEYWORDS);
    });

    it('lists the traps', function () {
        (new TrapFile(config('shieldon.honeypot.file')))->write(honeypotTraps());

        $this->artisan('shieldon:honeypot')
            ->expectsTable(['Path', 'Keyword'], [[HONEYPOT_TRAP, 'paypal'], ['/api/v2/orders/482107/refund', 'paypal']])
            ->expectsOutputToContain('Generated 2026-12-13')
            ->assertSuccessful();
    });

    it('says when there is no file to list or check, or it cannot be used', function (string $action) {
        $this->artisan('shieldon:honeypot '.$action)->expectsOutputToContain('does not exist: run "php artisan shieldon:honeypot generate"')->assertFailed();

        file_put_contents(config('shieldon.honeypot.file'), '{"version": 2}');

        $this->artisan('shieldon:honeypot '.$action)->expectsOutputToContain('cannot be used: The trap file must be an object with "version": 1.')->assertFailed();
    })->with(['list', 'check']);

    it('checks that no route took a trap since', function () {
        (new TrapFile(config('shieldon.honeypot.file')))->write(honeypotTraps());

        $this->artisan('shieldon:honeypot check')->expectsOutputToContain('None of the 2 traps is answered')->assertSuccessful();

        Route::post('/api/v2/orders/{order}/refund', fn () => 'refund')->name('orders.refund');
        app('router')->getRoutes()->refreshNameLookups();

        $this->artisan('shieldon:honeypot check')
            ->expectsOutputToContain('/api/v2/orders/482107/refund is answered by route orders.refund')
            ->expectsOutputToContain('1 of 2 traps are taken')
            ->assertFailed();
    });

    it('refuses an action it does not know', function () {
        $this->artisan('shieldon:honeypot rotate')->expectsOutputToContain('The action must be generate, list or check.')->assertFailed();
    });
});

describe('shieldon:doctor', function () {
    it('says the honeypot is not set up without its file, which is no warning', function () {
        expect(Artisan::call('shieldon:doctor'))->toBe(0)
            ->and(Artisan::output())->toMatch('/Honeypot not set up \(no \S+shieldon-honeypot\.json\): run "php artisan shieldon:honeypot generate" to use it \.* OK/');
    });

    it('says the honeypot does nothing with a file it cannot use', function () {
        file_put_contents(config('shieldon.honeypot.file'), '[]');

        expect(Artisan::call('shieldon:doctor'))->toBe(0)
            ->and(Artisan::output())->toContain('cannot be used, so the honeypot does nothing: The trap file must be an object');
    });

    it('says how many traps there are, and fails on one a route answers', function () {
        (new TrapFile(config('shieldon.honeypot.file')))->write(honeypotTraps());

        expect(Artisan::call('shieldon:doctor'))->toBe(0)
            ->and(Artisan::output())->toContain('2 traps in '.config('shieldon.honeypot.file').', generated 2026-12-13')
            // Not in production, and no proxy trusted.
            ->not->toContain('routes are not cached');

        Route::any('/checkout/{wallet}/capture/{token}', fn () => 'capture');
        app('router')->getRoutes()->refreshNameLookups();

        expect(Artisan::call('shieldon:doctor'))->toBe(1)
            ->and(Artisan::output())->toContain('the trap '.HONEYPOT_TRAP.' is answered by route /checkout/{wallet}/capture/{token}');
    });

    it('warns in production of routes not cached', function () {
        (new TrapFile(config('shieldon.honeypot.file')))->write(honeypotTraps());
        app()->detectEnvironment(fn () => 'production');

        try {
            Artisan::call('shieldon:doctor');
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }

        expect(Artisan::output())
            ->toMatch('/the routes are not cached, so every request reads the trap file and registers its 2 routes: run "php artisan route:cache" when you deploy \.* WARN/');
    });

    it('says nothing more of the honeypot while it is switched off', function () {
        app(SettingsRepository::class)->put(['pipeline.disabled' => ['honeypot']]);

        expect(Artisan::call('shieldon:doctor'))->toBe(0)
            ->and(Artisan::output())->toContain('Honeypot switched off')->not->toContain('is missing');
    });

    it('warns when it is switched off while a trap file puts decoys in the front end', function () {
        (new TrapFile(config('shieldon.honeypot.file')))->write(honeypotTraps());
        app()->forgetInstance(TrapFile::class);
        app(SettingsRepository::class)->put(['pipeline.disabled' => ['honeypot']]);

        Artisan::call('shieldon:doctor');
        expect(Artisan::output())->toMatch('/Honeypot switched off, yet .* holds 2 traps: requests to them get a 404 and no one is banned\. Switch it on on the Rule components page/');

        // A config/shieldon.php published before the stage existed.
        config()->set('shieldon.stages', array_values(array_filter(config('shieldon.stages'), fn (string $stage) => $stage !== HoneypotRule::class)));
        app(SettingsRepository::class)->put(['pipeline.disabled' => []]);
        Artisan::call('shieldon:doctor');
        expect(Artisan::output())->toContain('Add '.HoneypotRule::class.' to shieldon.stages');
    });

    it('fails without a path for the trap file, which the stage cannot be built without', function () {
        config()->set('shieldon.honeypot.file', null);
        app()->forgetInstance(TrapFile::class);

        expect(Artisan::call('shieldon:doctor'))->toBe(1)
            ->and(Artisan::output())
            ->toMatch('/Inspection stages shieldon\.honeypot\.file must be the path of the trap file\. \.* FAIL/')
            ->toContain('Honeypot shieldon.honeypot.file must be the path of the trap file; the honeypot does nothing until it is set');
    });
});
