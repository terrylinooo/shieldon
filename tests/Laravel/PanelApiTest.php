<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Settings\SettingsLoader;

beforeEach(function () {
    // These tests sign in as the app's users, through the viewShieldon gate.
    config()->set('shieldon.panel.auth', 'gate');
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    $this->admin = new GenericUser(['id' => 1, 'name' => 'admin']);
    $this->rules = app(RuleRepository::class);
    $this->logs = app(LogRepository::class);
    $this->now = Carbon::now()->toDateTimeImmutable();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Let the user with id 1 in, as an app's own gate would.
 */
function allowAdmins(): void
{
    Gate::define('viewShieldon', fn (GenericUser $user): bool => $user->getAuthIdentifier() === 1);
}

describe('access', function () {
    it('keeps guests and users the gate refuses out of every endpoint', function (string $method, string $uri) {
        allowAdmins();

        $this->json($method, $uri)->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 2, 'name' => 'someone']))->json($method, $uri)->assertForbidden();

        expect($this->rules->count())->toBe(0);
    })->with([
        ['GET', '/shieldon/api/dashboard'],
        ['GET', '/shieldon/api/rules'],
        ['POST', '/shieldon/api/rules'],
        ['GET', '/shieldon/api/rules/192.0.2.1'],
        ['PUT', '/shieldon/api/rules/192.0.2.1'],
        ['DELETE', '/shieldon/api/rules/192.0.2.1'],
        ['GET', '/shieldon/api/logs'],
        ['GET', '/shieldon/api/edge'],
        ['POST', '/shieldon/api/edge/test/cloudflare'],
        ['POST', '/shieldon/api/edge/sync'],
        ['GET', '/shieldon/api/settings'],
        ['PUT', '/shieldon/api/settings'],
        ['POST', '/shieldon/api/logo'],
        ['DELETE', '/shieldon/api/logo'],
        ['GET', '/shieldon/logo'],
        ['GET', '/shieldon'],
        ['GET', '/shieldon/rules'],
    ]);

    it('stays closed in every environment until the app defines the gate', function () {
        app()->detectEnvironment(fn () => 'local');

        $this->getJson('/shieldon/api/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/shieldon/api/dashboard')->assertForbidden();
    });

    it('refuses a change without the CSRF token of the session', function () {
        // The CSRF middleware lets every request through while unit tests run.
        allowAdmins();
        app()->detectEnvironment(fn () => 'production');

        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/rules', ['ip' => '192.0.2.1', 'type' => 'deny'])
            ->assertStatus(419);

        expect($this->rules->count())->toBe(0);

        $this->actingAs($this->admin)
            ->withSession(['_token' => 'token'])
            ->withHeader('X-CSRF-TOKEN', 'token')
            ->postJson('/shieldon/api/rules', ['ip' => '192.0.2.1', 'type' => 'deny'])
            ->assertCreated();
    });

    it('changes state only through POST, PUT and DELETE', function () {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'shieldon.panel.'));

        $changing = $routes->reject(fn ($route) => in_array('GET', $route->methods(), true))
            ->map(fn ($route) => $route->getActionMethod())
            ->values()
            ->all();

        expect($changing)->toEqualCanonicalizing([
            'store', 'update', 'destroy', 'update', 'store', 'destroy', 'test', 'test', 'sync',
            'store', 'remove', 'store', 'destroy', 'reset', 'refresh',
            'login', 'twoFactor', 'logout', 'confirm', 'begin', 'confirm', 'password', 'recoveryCodes', 'disable',
            'store', 'policy', 'update', 'password', 'resetTwoFactor', 'destroy',
            'store', 'destroy',
            'approve', 'reject',
            'network',
            'arrange', 'reset', 'check', 'trial', 'store', 'update', 'destroy',
        ])
            ->and($routes->every(fn ($route) => in_array('web', $route->gatherMiddleware(), true)))->toBeTrue();
    });
});

describe('dashboard', function () {
    beforeEach(function () {
        allowAdmins();
    });

    it('reports the rules, the logs and the setup', function () {
        $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $this->now));
        $this->rules->save(Rule::allow('192.0.2.2', $this->now));
        $this->logs->append(new LogEntry('192.0.2.9', Action::Deny, Reason::IpDenied, $this->now->modify('-1 hour')));
        $this->logs->append(new LogEntry('192.0.2.9', Action::Challenge, Reason::MinutelyLimit, $this->now->modify('-2 days')));

        $this->actingAs($this->admin)->getJson('/shieldon/api/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.generated_at', '2023-11-14T22:13:20+00:00')
            ->assertJsonPath('stats.days', 7)
            ->assertJsonPath('stats.rules', ['allow' => 1, 'deny' => 1, 'temporary_deny' => 0])
            ->assertJsonPath('stats.last_day', ['allow' => 0, 'deny' => 1, 'challenge' => 0, 'queue' => 0])
            ->assertJsonPath('stats.period', ['allow' => 0, 'deny' => 1, 'challenge' => 1, 'queue' => 0])
            ->assertJsonCount(7, 'stats.daily')
            ->assertJsonPath('stats.daily.6.count', 1)
            ->assertJsonPath('stats.daily.4.count', 1)
            ->assertJsonPath('status.enabled', true)
            ->assertJsonPath('status.captcha_driver', 'image')
            ->assertJsonPath('status.stages.0', 'IpRule')
            ->assertJsonPath('status.temporary_ban_seconds', 3600)
            ->assertJsonPath('status.escalation', false);
    });
});

describe('rules', function () {
    beforeEach(function () {
        allowAdmins();
    });

    it('lists rules newest first, a page at a time and by type', function () {
        foreach (range(1, 5) as $i) {
            $this->rules->save(Rule::deny('192.0.2.'.$i, Reason::ManualBan, $this->now->modify(sprintf('+%d seconds', $i))));
        }
        $this->rules->save(Rule::allow('198.51.100.1', $this->now, $this->now->modify('+1 hour')));

        $this->actingAs($this->admin)->getJson('/shieldon/api/rules?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta', ['total' => 6, 'page' => 2, 'per_page' => 2, 'last_page' => 3])
            ->assertJsonPath('data.0.ip', '192.0.2.3')
            ->assertJsonPath('data.1.ip', '192.0.2.2');

        $this->actingAs($this->admin)->getJson('/shieldon/api/rules?type=allow')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0', [
                'ip' => '198.51.100.1',
                'type' => 'allow',
                'reason' => 'ip_allowed',
                'created_at' => '2023-11-14T22:13:20+00:00',
                'expires_at' => '2023-11-14T23:13:20+00:00',
                'seconds_left' => 3600,
                'attempts' => 0,
                'last_attempt_at' => null,
                'edge' => null,
            ]);
    });

    it('finds the rule of one address', function () {
        $this->rules->save(Rule::deny('2001:db8::1', Reason::ManualBan, $this->now));

        $this->actingAs($this->admin)->getJson('/shieldon/api/rules?ip=2001:DB8:0::1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ip', '2001:db8::1');
        $this->actingAs($this->admin)->getJson('/shieldon/api/rules?ip=2001:db8::1&type=allow')
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->admin)->getJson('/shieldon/api/rules?ip=nonsense')
            ->assertUnprocessable()->assertJsonValidationErrors(['ip' => '"nonsense" is not a valid IP address.']);

        $this->actingAs($this->admin)->getJson('/shieldon/api/rules/2001:DB8::1')
            ->assertOk()->assertJsonPath('data.type', 'deny');
        $this->actingAs($this->admin)->getJson('/shieldon/api/rules/192.0.2.1')->assertNotFound();
    });

    it('refuses list filters it does not know', function (string $query, string $field) {
        $this->actingAs($this->admin)->getJson('/shieldon/api/rules?'.$query)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        ['type=block', 'type'],
        ['page=0', 'page'],
        ['per_page=101', 'per_page'],
    ]);

    it('bans and allows addresses, for good or for a while', function () {
        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/rules', ['ip' => '2001:DB8::1', 'type' => 'deny'])
            ->assertCreated()
            ->assertJsonPath('data.ip', '2001:db8::1')
            ->assertJsonPath('data.reason', 'manual_ban')
            ->assertJsonPath('data.expires_at', null);

        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/rules', ['ip' => '192.0.2.1', 'type' => 'allow', 'seconds' => 600])
            ->assertCreated()
            ->assertJsonPath('data.seconds_left', 600);

        expect($this->rules->find('2001:db8::1')?->type)->toBe(RuleType::Deny)
            ->and($this->rules->find('192.0.2.1')?->expiresAt?->getTimestamp())->toBe(1_700_000_600);
    });

    it('refuses a new rule for an address that has one', function () {
        $this->rules->save(Rule::allow('192.0.2.1', $this->now));

        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/rules', ['ip' => '192.0.2.1', 'type' => 'deny'])
            ->assertConflict()
            ->assertJsonPath('message', '192.0.2.1 already has a rule.');

        expect($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::Allow);
    });

    it('refuses a rule that does not fit', function (array $body, string $field) {
        $this->actingAs($this->admin)->postJson('/shieldon/api/rules', $body)
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        expect($this->rules->count())->toBe(0);
    })->with([
        [['type' => 'deny'], 'ip'],
        [['ip' => 'example.com', 'type' => 'deny'], 'ip'],
        [['ip' => '192.0.2.0/24', 'type' => 'deny'], 'ip'],
        [['ip' => '192.0.2.1'], 'type'],
        [['ip' => '192.0.2.1', 'type' => 'temporary_deny'], 'type'],
        [['ip' => '192.0.2.1', 'type' => 'deny', 'seconds' => 0], 'seconds'],
        [['ip' => '192.0.2.1', 'type' => 'deny', 'seconds' => 3_153_600_001], 'seconds'],
        [['ip' => '192.0.2.1', 'type' => 'deny', 'seconds' => 'soon'], 'seconds'],
    ]);

    it('replaces the rule of an address', function () {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $this->now, $this->now->modify('+1 hour')));

        $this->actingAs($this->admin)
            ->putJson('/shieldon/api/rules/192.0.2.1', ['type' => 'allow'])
            ->assertOk()
            ->assertJsonPath('data.type', 'allow')
            ->assertJsonPath('data.expires_at', null);

        $this->actingAs($this->admin)
            ->putJson('/shieldon/api/rules/192.0.2.1', ['type' => 'deny', 'seconds' => 60])
            ->assertOk()
            ->assertJsonPath('data.seconds_left', 60);

        $this->actingAs($this->admin)
            ->putJson('/shieldon/api/rules/192.0.2.1', ['ip' => '192.0.2.2', 'type' => 'deny'])
            ->assertUnprocessable()->assertJsonValidationErrors('ip');

        expect($this->rules->count())->toBe(1);
    });

    it('lifts a ban and starts the counts over, so the next request goes through', function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        config()->set('shieldon.stages', [RuleListRule::class, FrequencyFilter::class]);
        config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => 1, 'per_hour' => null, 'per_day' => null]);

        $this->get('/page')->assertOk();
        $this->get('/page')->assertForbidden();

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/rules/127.0.0.1')->assertNoContent();

        expect($this->rules->find('127.0.0.1'))->toBeNull();
        $this->get('/page')->assertOk();
    });

    it('can lift a ban and keep the counts', function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        config()->set('shieldon.stages', [RuleListRule::class, FrequencyFilter::class]);
        config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => 1, 'per_hour' => null, 'per_day' => null]);
        config()->set('shieldon.bans.temporary_seconds', null);

        $this->get('/page')->assertOk();
        $this->rules->save(Rule::deny('127.0.0.1', Reason::ManualBan, $this->now));

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/rules/127.0.0.1?reset_counters=0')->assertNoContent();

        $this->get('/page')->assertForbidden();
    });

    it('takes an allow back', function () {
        $this->rules->save(Rule::allow('192.0.2.1', $this->now));

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/rules/192.0.2.1')->assertNoContent();
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/rules/192.0.2.1')->assertNotFound();
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/rules/192.0.2.300')->assertNotFound();

        expect($this->rules->count())->toBe(0);
    });

    it('answers 404 when the rule is lifted between finding and deleting it', function () {
        $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $this->now));

        // A repository that finds the rule, but whose delete finds none,
        // as when another request lifts it in between.
        $this->app->instance(RuleRepository::class, new class($this->rules) implements RuleRepository
        {
            public function __construct(private RuleRepository $inner) {}

            public function find(string $ip): ?Rule
            {
                return $this->inner->find($ip);
            }

            public function save(Rule $rule): void
            {
                $this->inner->save($rule);
            }

            public function delete(string $ip, RuleType ...$types): bool
            {
                return false;
            }

            public function recordAttempt(string $ip, int $within, int $resetAfter): int
            {
                return $this->inner->recordAttempt($ip, $within, $resetAfter);
            }

            public function escalate(string $ip): bool
            {
                return $this->inner->escalate($ip);
            }

            public function lift(string $ip): bool
            {
                return $this->inner->lift($ip);
            }

            public function list(?RuleType $type = null, int $limit = 50, int $offset = 0): array
            {
                return $this->inner->list($type, $limit, $offset);
            }

            public function count(?RuleType $type = null): int
            {
                return $this->inner->count($type);
            }

            public function edgeBans(bool $manual, int $limit, ?Rule $after = null): array
            {
                return $this->inner->edgeBans($manual, $limit, $after);
            }

            public function countEdgeBans(): int
            {
                return $this->inner->countEdgeBans();
            }

            public function prune(DateTimeImmutable $cutoff): int
            {
                return $this->inner->prune($cutoff);
            }
        });

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/rules/192.0.2.1')->assertNotFound();
    });
});

describe('logs', function () {
    beforeEach(function () {
        allowAdmins();
        $this->logs->append(new LogEntry('192.0.2.1', Action::Deny, Reason::IpDenied, $this->now->modify('-3 days'), 'detail', 'POST', '/login', 'curl/8'));
        $this->logs->append(new LogEntry('192.0.2.2', Action::Challenge, Reason::MinutelyLimit, $this->now->modify('-2 days')));
        $this->logs->append(new LogEntry('192.0.2.1', Action::Challenge, Reason::MinutelyLimit, $this->now->modify('-1 day')));
        $this->logs->append(new LogEntry('2001:db8::1', Action::Queue, Reason::OnlineLimitReached, $this->now));
    });

    it('lists the log newest first, a page at a time', function () {
        $this->actingAs($this->admin)->getJson('/shieldon/api/logs?per_page=3')
            ->assertOk()
            ->assertJsonPath('meta', ['total' => 4, 'page' => 1, 'per_page' => 3, 'last_page' => 2])
            ->assertJsonPath('data.0.ip', '2001:db8::1')
            ->assertJsonPath('data.2.ip', '192.0.2.2');

        $this->actingAs($this->admin)->getJson('/shieldon/api/logs?per_page=3&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'id' => 1,
                'ip' => '192.0.2.1',
                'action' => 'deny',
                'reason' => 'ip_denied',
                'detail' => 'detail',
                'method' => 'POST',
                'path' => '/login',
                'user_agent' => 'curl/8',
                'occurred_at' => '2023-11-11T22:13:20+00:00',
            ]);
    });

    it('filters the log', function (string $query, array $ips) {
        $this->actingAs($this->admin)->getJson('/shieldon/api/logs?'.$query)
            ->assertOk()
            ->assertJsonPath('meta.total', count($ips))
            ->assertJsonPath('data.*.ip', $ips);
    })->with([
        'by address' => ['ip=192.0.2.1', ['192.0.2.1', '192.0.2.1']],
        'by IPv6 address' => ['ip=2001:DB8:0:0::1', ['2001:db8::1']],
        'by action' => ['action=challenge', ['192.0.2.1', '192.0.2.2']],
        'by reason' => ['reason=online_limit_reached', ['2001:db8::1']],
        'by time' => ['since=2023-11-12T22:13:20Z&until=2023-11-14T07:13:20%2B08:00', ['192.0.2.1', '192.0.2.2']],
        'by time, as the panel sends it' => ['since=2023-11-12T22:13:20.000Z&until=2023-11-13T23:13:20.000Z', ['192.0.2.1', '192.0.2.2']],
        'by everything' => ['ip=192.0.2.1&action=challenge&since=2023-11-01', ['192.0.2.1']],
    ]);

    it('names the address it refuses', function () {
        $this->actingAs($this->admin)->getJson('/shieldon/api/logs?ip=192.0.2.0/24')
            ->assertUnprocessable()->assertJsonValidationErrors(['ip' => '"192.0.2.0/24" is not a valid IP address.']);
    });

    it('refuses filters it does not know', function (string $query, string $field) {
        $this->actingAs($this->admin)->getJson('/shieldon/api/logs?'.$query)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        ['ip=example.com', 'ip'],
        ['action=allowlist', 'action'],
        ['reason=nope', 'reason'],
        ['since=yesterday-ish', 'since'],
        ['since=tomorrow', 'since'],
        ['until=%2B1%20day', 'until'],
        ['until=2023-11-14%2022:13', 'until'],
        ['since=2023-02-30', 'since'],
        ['until=2023-11-14T25:00Z', 'until'],
        ['ip=192.0.2.01', 'ip'],
        ['per_page=0', 'per_page'],
    ]);
});

describe('settings', function () {
    beforeEach(function () {
        allowAdmins();
    });

    it('offers every CAPTCHA driver: the built-in, the configured and the app\'s own', function () {
        config()->set('shieldon.captcha.drivers.image_large', ['length' => 8]);
        app(CaptchaManager::class)->extend('hcaptcha', fn () => null);

        $settings = collect($this->actingAs($this->admin)->getJson('/shieldon/api/settings')->assertOk()->json('settings'))->keyBy('key');

        expect($settings['captcha.driver']['choices'])->toBe(['image', 'pow', 'slider', 'recaptcha', 'recaptcha_v3', 'turnstile', 'image_large', 'hcaptcha']);
    });

    it('lists every editable setting with its type, value and default', function () {
        config()->set('shieldon.filters.frequency.per_minute', 60);
        app(SettingsRepository::class)->put(['filters.frequency.per_minute' => 30]);

        $settings = collect($this->actingAs($this->admin)->getJson('/shieldon/api/settings')->assertOk()->json('settings'))
            ->keyBy('key');

        expect($settings['filters.frequency.per_minute'])->toBe([
            'key' => 'filters.frequency.per_minute',
            'type' => 'nullable_int',
            'min' => 1,
            'max' => null,
            'choices' => [],
            'suggestions' => [],
            'value' => 30,
            'default' => 60,
            'stored' => true,
            'stage' => 'frequency',
        ])
            ->and($settings['bans.temporary_seconds']['stage'])->toBe('rule_list')
            ->and($settings['captcha.driver']['stage'])->toBeNull()
            // The pipeline's order changes on the Rule components page only.
            ->and($settings)->not->toHaveKey('pipeline.order')
            ->and($settings['notifications.events']['choices'])->toBe(['ban_escalated', 'temporary_ban', 'manual_ban', 'honeypot_ban', 'probe_ban', 'stage_ban', 'approval_requested'])
            ->and($settings['captcha.driver']['choices'])->toBe(['image', 'pow', 'slider', 'recaptcha', 'recaptcha_v3', 'turnstile'])
            ->and($settings['captcha.driver']['suggestions'])->toBe([])
            ->and($settings['rules.ip.allow']['stored'])->toBeFalse()
            ->and($settings)->not->toHaveKey('stages')
            ->and($settings)->not->toHaveKey('captcha.drivers.recaptcha.secret_key');
    });

    it('refuses the pipeline\'s order and switches, which change on the Rule components page', function (string $key) {
        $this->actingAs($this->admin)->putJson('/shieldon/api/settings', [
            'values' => $key === 'forget' ? [] : [$key => []],
            'forget' => $key === 'forget' ? ['pipeline.order'] : [],
        ])->assertUnprocessable()->assertJsonValidationErrors([$key === 'forget' ? 'pipeline.order' : $key]);

        expect(app(SettingsRepository::class)->all())->toBe([]);
    })->with(['pipeline.order', 'pipeline.disabled', 'forget']);

    it('stores and forgets settings in one change, which the firewall uses next', function () {
        app(SettingsRepository::class)->put(['filters.frequency.per_hour' => 10]);

        $response = $this->actingAs($this->admin)->putJson('/shieldon/api/settings', [
            'values' => ['filters.frequency.per_minute' => '20', 'rules.ip.deny' => ['203.0.113.0/24']],
            'forget' => ['filters.frequency.per_hour'],
        ])->assertOk();

        $settings = collect($response->json('settings'))->keyBy('key');

        expect($settings['filters.frequency.per_minute']['value'])->toBe(20)
            ->and($settings['filters.frequency.per_hour'])->toMatchArray(['value' => 1000, 'stored' => false])
            ->and(app(SettingsRepository::class)->all())->toBe([
                'filters.frequency.per_minute' => 20,
                'rules.ip.deny' => ['203.0.113.0/24'],
            ])
            ->and(app(SettingsLoader::class)->load()->get('rules.ip.deny'))->toBe(['203.0.113.0/24']);
    });

    it('refuses a change that does not fit and stores none of it', function (array $body, string $field, string $message) {
        $this->actingAs($this->admin)->putJson('/shieldon/api/settings', $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message]);

        expect(app(SettingsRepository::class)->all())->toBe([]);
    })->with([
        'below the minimum' => [
            ['values' => ['filters.cookie.limit' => 0, 'pages.show_reason' => true], 'forget' => []],
            'filters.cookie.limit', 'must be at least 1',
        ],
        'not editable' => [
            ['values' => ['stages' => []], 'forget' => []],
            'values', '"stages" is not a setting that can be changed at run time.',
        ],
        'bad range' => [
            ['values' => ['rules.ip.allow' => ['10.0.0.0/33']], 'forget' => []],
            'rules.ip.allow', 'Setting "rules.ip.allow"',
        ],
        'not a choice' => [
            ['values' => ['notifications.events' => ['every_request']], 'forget' => []],
            'notifications.events', 'does not accept "every_request"',
        ],
        'unusable driver' => [
            ['values' => ['captcha.driver' => 'hcaptcha'], 'forget' => []],
            'values', 'The CAPTCHA driver "hcaptcha" cannot be used',
        ],
        'inconsistent' => [
            ['values' => ['bans.escalation.within' => 60, 'bans.escalation.reset_after' => 30], 'forget' => []],
            'bans.escalation.within', 'must not be greater than',
        ],
        'no shape' => [['values' => 'all'], 'values', 'must be an array'],
    ]);
});
