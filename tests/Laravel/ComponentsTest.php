<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\InvalidComponent;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Audit\AuditEntry;
use Shieldon\Laravel\Audit\AuditQuery;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Inspection\PipelineChanges;
use Shieldon\Laravel\Storage\AuditStore;
use Shieldon\Laravel\Storage\ComponentStore;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_765_000_000));
    // A store of this process only: the lock every change takes must not
    // be shared with the tests running in parallel.
    config()->set('cache.default', 'array');
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
    $this->components = app(ComponentRepository::class);
    $this->settings = app(SettingsRepository::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Sign in to the panel as one of its accounts.
 */
function componentsSignIn(object $test, string $username = 'admin', string $password = 'correct horse battery'): void
{
    $test->postJson('/shieldon/api/auth/login', ['username' => $username, 'password' => $password])->assertOk();
}

/**
 * The stages as GET components lists them, id => switched on.
 *
 * @return array<string, bool>
 */
function pipelineSwitches(object $test): array
{
    $switches = [];

    foreach ($test->getJson('/shieldon/api/components')->assertOk()->json('stages') as $stage) {
        $switches[$stage['id']] = $stage['enabled'];
    }

    return $switches;
}

/**
 * The default order with $ids moved to the end, in the order given.
 *
 * @param  list<string>  $ids
 * @return list<string>
 */
function orderWith(object $test, array $ids): array
{
    return [...array_values(array_diff(array_keys(pipelineSwitches($test)), $ids)), ...$ids];
}

/**
 * Forget what the firewall built for the requests before, as the next
 * PHP-FPM request starts without it.
 */
function freshFirewall(): void
{
    foreach ([Settings::class, PipelineLayout::class, InspectionPipeline::class, Firewall::class] as $class) {
        app()->forgetInstance($class);
    }
}

/**
 * @return array<string, mixed>
 */
function componentInput(array $overrides = []): array
{
    return [
        'name' => 'Block the admin area',
        'description' => 'Only the office opens /admin.',
        'match' => 'all',
        'action' => 'deny',
        'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/admin']],
        ...$overrides,
    ];
}

/**
 * @return list<AuditEntry>
 */
function componentAudit(): array
{
    return array_values(array_filter(
        array_reverse(app(AuditStore::class)->query(new AuditQuery(limit: 1000))),
        static fn (AuditEntry $entry): bool => $entry->resource === 'components',
    ));
}

describe('the Rule components page', function () {
    it('lists every stage in order: the configured ones on, Shieldon\'s others off, with what each does', function () {
        componentsSignIn($this);

        $response = $this->getJson('/shieldon/api/components')->assertOk();

        expect(pipelineSwitches($this))->toBe([
            'ip' => true,
            'rule_list' => true,
            'trusted_bots' => true,
            'honeypot' => true,
            'probes' => true,
            'user_agent' => true,
            'header' => true,
            'rdns' => false,
            'frequency' => true,
            'cookie' => false,
            'referer' => false,
            'multi_session' => false,
            'session_limit' => false,
        ])
            ->and($response->json('stages.0'))->toMatchArray([
                'id' => 'ip',
                'name' => 'IP addresses',
                'kind' => 'rule',
                'source' => 'builtin',
                'class' => 'Shieldon\\Core\\Inspection\\Rules\\IpRule',
                'component' => null,
                'described' => true,
                'verdicts' => ['allow', 'deny'],
                'cost' => 'memory',
                'settings' => ['rules.ip.allow', 'rules.ip.deny', 'rules.ip.deny_all'],
            ])
            ->and($response->json('stages.3'))->toMatchArray([
                'id' => 'honeypot',
                'kind' => 'rule',
                'class' => 'Shieldon\\Core\\Inspection\\Rules\\HoneypotRule',
                'verdicts' => ['deny'],
                'cost' => 'memory',
                'settings' => ['honeypot.ban_cross_site', 'honeypot.ban_seconds'],
            ])
            ->and($response->json('stages.4'))->toMatchArray([
                'id' => 'probes',
                'kind' => 'rule',
                'class' => 'Shieldon\\Core\\Inspection\\Rules\\ProbeRule',
                'verdicts' => ['deny'],
                'cost' => 'memory',
                'settings' => [
                    'probes.ban_after', 'probes.ban_cross_site', 'probes.ban_seconds', 'probes.ban_window',
                    'probes.disabled_groups', 'probes.enabled_groups', 'probes.exceptions', 'probes.patterns',
                ],
            ])
            ->and($response->json('stages.8.settings'))->toContain('filters.frequency.per_minute')
            ->and($response->json('components'))->toBe([])
            ->and($response->json('stored'))->toBeFalse()
            ->and($response->json('differs'))->toBeFalse()
            ->and($response->json('unknown'))->toBe([])
            ->and($response->json('conditions.fields.path'))->toBe(['prefix', 'equals', 'glob'])
            ->and($response->json('conditions.limits'))->toBe(['name' => 100, 'description' => 500, 'conditions' => 20, 'value' => 512, 'stars' => 8, 'components' => 100]);
    });

    it('lets a viewer read the pipeline but change nothing', function () {
        $this->accounts->create('viewer', 'Vic', 'viewer long password', Role::Viewer);
        componentsSignIn($this, 'viewer', 'viewer long password');
        $component = $this->components->add(Component::fromArray(componentInput()));

        $this->getJson('/shieldon/api/components')->assertOk();
        $this->postJson('/shieldon/api/components/pipeline/check', ['order' => [], 'disabled' => []])->assertUnprocessable();
        $this->putJson('/shieldon/api/components/pipeline', ['order' => [], 'disabled' => []])->assertForbidden()->assertJson(['permission' => 'components:update']);
        $this->postJson('/shieldon/api/components', componentInput())->assertForbidden()->assertJson(['permission' => 'components:create']);
        $this->putJson('/shieldon/api/components/'.$component->id, componentInput())->assertForbidden();
        $this->deleteJson('/shieldon/api/components/'.$component->id)->assertForbidden();

        expect($this->components->all())->toHaveCount(1)
            ->and($this->settings->all())->toBe([]);
    });

    it('keeps the page from an account without components:view', function () {
        $this->accounts->create('ops', '', 'ops long password', Role::Viewer, Permissions::of(['rules:view']));
        componentsSignIn($this, 'ops', 'ops long password');

        $this->getJson('/shieldon/api/components')->assertForbidden();
        $this->postJson('/shieldon/api/components/trial', ['ip' => '192.0.2.1'])->assertForbidden();
    });
});

describe('the order', function () {
    beforeEach(function () {
        componentsSignIn($this);
    });

    it('stores the order and the switches, which the next request runs, and audits them', function () {
        $order = orderWith($this, ['header']);

        $response = $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => ['header', 'rdns', 'cookie', 'referer', 'multi_session', 'session_limit']])
            ->assertOk();

        expect(array_column($response->json('stages'), 'id'))->toBe($order)
            ->and($response->json('stored'))->toBeTrue()
            ->and($response->json('differs'))->toBeTrue()
            ->and($response->json('moved'))->toBeTrue()
            ->and($response->json('overrides'))->toBe(['enabled' => [], 'disabled' => ['header']])
            // Only what differs from the configuration: the stages it has off stay unsaved.
            ->and($this->settings->all())->toEqual([
                'pipeline.disabled' => ['header'],
                'pipeline.order' => $order,
            ])
            ->and(pipelineSwitches($this))->toMatchArray(['header' => false, 'ip' => true]);

        $entries = componentAudit();

        expect($entries)->toHaveCount(1)
            ->and($entries[0]->event)->toBe('components.arrange')
            ->and($entries[0]->target)->toBe('pipeline')
            ->and($entries[0]->before)->toBe(['order' => null, 'enabled' => [], 'disabled' => []])
            ->and($entries[0]->after)->toBe(['order' => $order, 'enabled' => [], 'disabled' => ['header']]);

        // Saving the same order again records nothing.
        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => ['header', 'rdns', 'cookie', 'referer', 'multi_session', 'session_limit']])->assertOk();

        freshFirewall();

        expect(componentAudit())->toHaveCount(1)
            ->and(app(PipelineLayout::class)->isEnabled('header'))->toBeFalse()
            ->and(app(PipelineLayout::class)->ids())->toBe($order);
    });

    it('refuses an order with an error and says why, storing nothing', function () {
        $response = $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, ['trusted_bots']), 'disabled' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['order']);

        expect($response->json('findings.0'))->toBe(['problem' => 'allow_after_filter', 'severity' => 'error', 'stage' => 'trusted_bots', 'other' => 'frequency'])
            ->and($this->settings->all())->toBe([])
            ->and(componentAudit())->toBe([]);
    });

    it('stores an order with a component that allows after a filter, warning of it', function () {
        $component = $this->components->add(Component::fromArray(componentInput(['action' => 'allow'])));
        $stage = 'component:'.$component->id;

        $response = $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, [$stage]), 'disabled' => []])->assertOk();

        expect($response->json('findings'))->toContain(['problem' => 'custom_allow_after_filter', 'severity' => 'warning', 'stage' => $stage, 'other' => 'frequency'])
            ->and($this->settings->all()['pipeline.enabled'])->toContain($stage);
    });

    it('checks an order without storing it', function () {
        $this->postJson('/shieldon/api/components/pipeline/check', ['order' => orderWith($this, ['rule_list']), 'disabled' => []])
            ->assertOk()
            ->assertJsonPath('findings.0', ['problem' => 'bans_skipped', 'severity' => 'error', 'stage' => 'trusted_bots', 'other' => 'rule_list'])
            ->assertJsonPath('findings.1', ['problem' => 'allow_after_filter', 'severity' => 'error', 'stage' => 'rule_list', 'other' => 'frequency'])
            ->assertJsonPath('findings.2.problem', 'manual_rules_shadowed');

        expect($this->settings->all())->toBe([]);
    });

    it('asks for the password again before switching off the stored rules while bans are on', function () {
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));
        $off = ['rule_list', 'rdns', 'cookie', 'referer', 'multi_session', 'session_limit'];
        $order = array_keys(pipelineSwitches($this));

        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => $off])->assertStatus(423);
        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => $order])->assertStatus(423);
        // Any other change needs none.
        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => ['header', ...array_slice($off, 1)]])->assertOk();

        expect($this->settings->all())->toBe(['pipeline.disabled' => ['header']]);

        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertOk();
        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => $off])->assertOk();

        expect($this->settings->all())->toBe(['pipeline.disabled' => ['rule_list']]);
    });

    it('goes back to the configuration, audited', function () {
        $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, ['header']), 'disabled' => ['header']])->assertOk();

        $response = $this->deleteJson('/shieldon/api/components/pipeline')->assertOk();

        expect($response->json('stored'))->toBeFalse()
            ->and($response->json('differs'))->toBeFalse()
            ->and($this->settings->all())->toBe([])
            ->and(array_map(static fn (AuditEntry $entry): string => $entry->event, componentAudit()))->toBe(['components.arrange', 'components.reset'])
            ->and(componentAudit()[1]->before)->toMatchArray(['disabled' => ['header']])
            ->and(componentAudit()[1]->after)->toBe(['order' => null, 'enabled' => [], 'disabled' => []]);

        // Nothing stored: nothing to audit.
        $this->deleteJson('/shieldon/api/components/pipeline')->assertOk();

        expect(componentAudit())->toHaveCount(2);
    });

    it('asks for the password again before letting a component allow past the bans', function () {
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));
        $component = $this->components->add(Component::fromArray(componentInput(['action' => 'allow'])));
        $stage = 'component:'.$component->id;
        $order = [$stage, ...array_values(array_diff(array_keys(pipelineSwitches($this)), [$stage]))];

        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => []])->assertStatus(423);

        expect($this->settings->all())->toBe([]);

        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertOk();
        $response = $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => []])->assertOk();

        // Inside the confirmation window, the findings still say what it loosens.
        expect(array_column($response->json('findings'), 'problem'))->toContain('custom_bans_skipped', 'custom_allow_before_ip');
    });

    it('asks for the password again before a reset that leaves the stored rules off', function () {
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));
        config()->set('shieldon.stages', array_values(array_filter(config('shieldon.stages'), static fn (string $class): bool => ! str_ends_with($class, 'RuleListRule'))));
        $this->settings->put(['pipeline.enabled' => ['rule_list']]);

        $this->deleteJson('/shieldon/api/components/pipeline')->assertStatus(423);

        expect($this->settings->all())->toBe(['pipeline.enabled' => ['rule_list']]);

        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertOk();

        $this->deleteJson('/shieldon/api/components/pipeline')
            ->assertOk()
            ->assertJsonPath('findings.0.problem', 'stored_rules_off');

        expect($this->settings->all())->toBe([]);
    });

    it('refuses a change made against a pipeline someone else has changed since', function () {
        $version = $this->getJson('/shieldon/api/components')->assertOk()->json('version');
        $component = $this->components->add(Component::fromArray(componentInput()));
        $order = orderWith($this, ['header']);

        expect($version)->toBeString()->not->toBe($this->getJson('/shieldon/api/components')->json('version'));

        $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => [], 'version' => $version])
            ->assertConflict()
            ->assertJsonPath('stale', true);
        $this->putJson('/shieldon/api/components/'.$component->id, [...componentInput(['name' => 'Renamed']), 'version' => $version])->assertConflict();
        app(UpdateSettings::class)(['pipeline.disabled' => ['header']]);
        $this->deleteJson('/shieldon/api/components/pipeline', ['version' => $version])->assertConflict();

        expect($this->settings->all())->toBe(['pipeline.disabled' => ['header']])
            ->and($this->components->find((int) $component->id)?->name)->toBe('Block the admin area')
            ->and(componentAudit())->toHaveCount(0);

        $fresh = $this->getJson('/shieldon/api/components')->json('version');
        $saved = $this->putJson('/shieldon/api/components/pipeline', ['order' => $order, 'disabled' => [], 'version' => $fresh])->assertOk();

        // The answer carries the version of what was just stored.
        expect($saved->json('version'))->not->toBe($fresh)
            ->and($saved->json('version'))->toBe($this->getJson('/shieldon/api/components')->json('version'));
    });

    it('answers 409 while another change holds the pipeline', function () {
        app()->when(PipelineChanges::class)->needs('$wait')->give(0);
        $lock = Cache::lock(PipelineChanges::LOCK, 10);
        $lock->get();

        $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, ['header']), 'disabled' => []])->assertStatus(409);
        $this->postJson('/shieldon/api/components', componentInput())->assertStatus(409);
        $this->deleteJson('/shieldon/api/components/pipeline')->assertStatus(409);

        $lock->release();

        expect($this->settings->all())->toBe([])
            ->and($this->components->all())->toBe([]);
    });

    it('follows the configuration for every stage the page did not switch, after a save', function () {
        $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, ['header']), 'disabled' => ['rdns', 'referer', 'multi_session', 'session_limit']])->assertOk();

        // The cookie filter was switched on on the page; the configuration now adds the rDNS rule and drops the header rule.
        config()->set('shieldon.stages', array_values(array_diff([...config('shieldon.stages'), RdnsRule::class], [HeaderRule::class])));
        freshFirewall();

        $layout = app(PipelineLayout::class);

        expect($layout->isEnabled('rdns'))->toBeTrue()
            ->and($layout->isEnabled('header'))->toBeFalse()
            ->and($layout->isEnabled('cookie'))->toBeTrue()
            ->and(array_slice($layout->ids(), -1))->toBe(['header']);
    });

    it('refuses an order that does not name each stage once', function (array $body, string $field) {
        $this->putJson('/shieldon/api/components/pipeline', $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
        $this->postJson('/shieldon/api/components/pipeline/check', $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    })->with([
        'a stage missing' => [['order' => ['ip'], 'disabled' => []], 'order'],
        'a stage unknown' => [['order' => ['ip', 'nope'], 'disabled' => []], 'order'],
        'no order' => [['disabled' => []], 'order'],
        'an order that is not a list' => [['order' => 'ip', 'disabled' => []], 'order'],
        'a switch that is not text' => [['order' => [], 'disabled' => [1]], 'disabled.0'],
    ]);

    it('refuses the order through the settings endpoint', function () {
        $this->putJson('/shieldon/api/settings', ['values' => ['pipeline.disabled' => ['ip']], 'forget' => []])
            ->assertUnprocessable();

        expect($this->settings->all())->toBe([]);
    });
});

describe('a component', function () {
    beforeEach(function () {
        componentsSignIn($this);
    });

    it('is built switched off, then blocks once switched on, logged with its name', function () {
        Route::middleware('shieldon')->get('/admin/users', fn () => 'users');
        config()->set('shieldon.pages.show_reason', true);

        $response = $this->postJson('/shieldon/api/components', componentInput(['name' => ' Block the admin area ']))->assertCreated();
        $id = $response->json('data.id');

        expect($response->json('data'))->toBe([
            'id' => $id,
            'stage' => 'component:'.$id,
            'name' => 'Block the admin area',
            'description' => 'Only the office opens /admin.',
            'match' => 'all',
            'action' => 'deny',
            'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/admin', 'header' => null, 'negate' => false]],
            'enabled' => false,
        ]);

        $this->get('/admin/users')->assertOk();

        $this->putJson('/shieldon/api/components/pipeline', ['order' => array_keys(pipelineSwitches($this)), 'disabled' => []])->assertOk();
        freshFirewall();

        $this->getJson('/admin/users')->assertForbidden()->assertJson(['reason' => 'custom_rule']);
        freshFirewall();
        // A component is placed before the first filter by default.
        expect($this->getJson('/shieldon/api/dashboard')->assertOk()->json('status.stages'))
            ->toBe(['IpRule', 'RuleListRule', 'TrustedBotRule', 'HoneypotRule', 'ProbeRule', 'UserAgentRule', 'HeaderRule', 'RdnsRule', 'component:'.$id, 'FrequencyFilter', 'CookieFilter', 'RefererFilter', 'MultiSessionFilter', 'SessionLimitFilter']);

        $log = app(LogRepository::class)->query(new LogQuery);

        expect($log[0]->reason)->toBe(Reason::CustomRule)
            ->and($log[0]->detail)->toBe('Block the admin area')
            ->and(componentAudit()[0]->event)->toBe('components.create')
            ->and(componentAudit()[0]->after)->toMatchArray(['id' => $id, 'name' => 'Block the admin area', 'action' => 'deny']);
    });

    it('refuses a component that does not fit, naming the field', function (array $overrides, string $field) {
        $this->postJson('/shieldon/api/components', componentInput($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect($this->components->all())->toBe([]);
    })->with([
        'no name' => [['name' => ''], 'name'],
        'a name too long' => [['name' => str_repeat('a', 101)], 'name'],
        'an action not known' => [['action' => 'ban'], 'action'],
        'no conditions' => [['conditions' => []], 'conditions'],
        'conditions not a list' => [['conditions' => ['a' => ['field' => 'path']]], 'conditions'],
        'a field not known' => [['conditions' => [['field' => 'query', 'operator' => 'equals', 'value' => 'a']]], 'conditions.0.field'],
        'a path without a slash' => [['conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => 'admin']]], 'conditions.0.value'],
        'an address range not one' => [['conditions' => [['field' => 'ip', 'operator' => 'in_range', 'value' => '10.0.0.0/33']]], 'conditions.0.value'],
    ]);

    it('stores only the fields a component has', function () {
        $id = $this->postJson('/shieldon/api/components', componentInput(['id' => 99, 'enabled' => true, 'created_at' => 1]))->assertCreated()->json('data.id');

        expect($id)->not->toBe(99)
            ->and(DB::table('shieldon_components')->where('id', $id)->value('created_at'))->toBe(1_765_000_000)
            ->and(pipelineSwitches($this)['component:'.$id])->toBeFalse();
    });

    it('refuses more components than a site may build', function () {
        for ($i = 0; $i < Component::MAX_COMPONENTS; $i++) {
            DB::table('shieldon_components')->insert(['name' => 'C'.$i, 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => '[{"field":"method","operator":"equals","value":"PUT"}]', 'created_at' => 0, 'updated_at' => 0]);
        }

        app(ComponentStore::class)->refresh();

        $this->postJson('/shieldon/api/components', componentInput())->assertUnprocessable()->assertJsonValidationErrors(['name']);
    });

    it('is changed, and audited before and after', function () {
        $component = $this->components->add(Component::fromArray(componentInput()));

        $this->putJson('/shieldon/api/components/'.$component->id, componentInput(['action' => 'challenge', 'match' => 'any']))
            ->assertOk()
            ->assertJsonPath('data.action', 'challenge')
            ->assertJsonPath('data.enabled', false);

        $entry = componentAudit()[0];

        expect($this->components->find((int) $component->id)?->action)->toBe(ComponentAction::Challenge)
            ->and($entry->event)->toBe('components.update')
            ->and($entry->before['action'])->toBe('deny')
            ->and($entry->after['action'])->toBe('challenge');
    });

    it('refuses a change that would make one that is on block before the IP rule', function () {
        $component = $this->components->add(Component::fromArray(componentInput(['action' => 'allow'])));
        $stage = 'component:'.$component->id;
        $first = [$stage, ...array_values(array_diff(array_keys(pipelineSwitches($this)), [$stage]))];
        $this->putJson('/shieldon/api/components/pipeline', ['order' => $first, 'disabled' => []])->assertOk();

        $this->putJson('/shieldon/api/components/'.$component->id, componentInput(['action' => 'deny']))
            ->assertUnprocessable()
            ->assertJsonPath('findings.0', ['problem' => 'allow_list_shadowed', 'severity' => 'error', 'stage' => 'ip', 'other' => $stage])
            ->assertJsonPath('findings.1.problem', 'manual_rules_shadowed');

        expect($this->components->find((int) $component->id)?->action)->toBe(ComponentAction::Allow);

        // Switched off, it may be anything: it is judged when switched on.
        $this->putJson('/shieldon/api/components/pipeline', ['order' => $first, 'disabled' => [$stage]])->assertOk();
        $this->putJson('/shieldon/api/components/'.$component->id, componentInput(['action' => 'deny']))->assertOk();
    });

    it('asks for the password again before one that is on turns into an allow past the bans', function () {
        $component = $this->components->add(Component::fromArray(componentInput()));
        $stage = 'component:'.$component->id;
        $ids = array_keys(pipelineSwitches($this));
        // Between the IP rule and the stored rules: stored as it is, unjudged.
        app(UpdateSettings::class)(['pipeline.order' => ['ip', $stage, ...array_values(array_diff($ids, ['ip', $stage]))], 'pipeline.enabled' => [$stage]]);
        Carbon::setTestNow(Carbon::now()->addSeconds(PanelAuth::CONFIRM_SECONDS + 1));

        $this->putJson('/shieldon/api/components/'.$component->id, componentInput(['action' => 'allow']))->assertStatus(423);

        expect($this->components->find((int) $component->id)?->action)->toBe(ComponentAction::Deny);

        $this->postJson('/shieldon/api/auth/confirm', ['password' => 'correct horse battery'])->assertOk();
        $this->putJson('/shieldon/api/components/'.$component->id, componentInput(['action' => 'allow']))->assertOk();

        expect($this->components->find((int) $component->id)?->action)->toBe(ComponentAction::Allow);
    });

    it('is deleted with its place in the stored order and switches', function () {
        $component = $this->components->add(Component::fromArray(componentInput()));
        $stage = 'component:'.$component->id;
        $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, [$stage]), 'disabled' => ['rdns', 'cookie', 'referer', 'multi_session', 'session_limit']])->assertOk();

        expect($this->settings->all()['pipeline.enabled'])->toBe([$stage]);

        $this->deleteJson('/shieldon/api/components/'.$component->id)->assertNoContent();

        expect($this->components->all())->toBe([])
            // Without it the order is the default again: forgotten.
            ->and($this->settings->all())->not->toHaveKey('pipeline.order')
            ->and($this->settings->all())->not->toHaveKey('pipeline.enabled')
            ->and(array_map(static fn (AuditEntry $entry): string => $entry->event, componentAudit()))->toBe(['components.arrange', 'components.delete'])
            ->and(componentAudit()[1]->before['name'])->toBe('Block the admin area')
            ->and($this->getJson('/shieldon/api/components')->json('unknown'))->toBe([]);
    });

    it('keeps a stored order that still differs from the default once one is deleted', function () {
        $component = $this->components->add(Component::fromArray(componentInput()));
        $stage = 'component:'.$component->id;
        $this->putJson('/shieldon/api/components/pipeline', ['order' => orderWith($this, ['header', $stage]), 'disabled' => ['rdns', 'cookie', 'referer', 'multi_session', 'session_limit']])->assertOk();

        $this->deleteJson('/shieldon/api/components/'.$component->id)->assertNoContent();

        expect($this->settings->all()['pipeline.order'])->toBe(orderWith($this, ['header']));
    });

    it('is not deleted against a pipeline someone else has changed since', function () {
        $component = $this->components->add(Component::fromArray(componentInput()));
        $version = $this->getJson('/shieldon/api/components')->json('version');
        app(UpdateSettings::class)(['pipeline.disabled' => ['header']]);

        $this->deleteJson('/shieldon/api/components/'.$component->id, ['version' => $version])->assertConflict();

        expect($this->components->all())->toHaveCount(1);

        $this->deleteJson('/shieldon/api/components/'.$component->id, ['version' => $this->getJson('/shieldon/api/components')->json('version')])->assertNoContent();
    });

    it('answers 404 for a component that is not there', function (string $method) {
        $this->json($method, '/shieldon/api/components/42', componentInput())->assertNotFound();
    })->with(['PUT', 'DELETE']);
});

describe('the dry run', function () {
    beforeEach(function () {
        componentsSignIn($this);
    });

    it('says which stage would decide a request, skipping those that count, store or look up', function () {
        $this->settings->put(['rules.user_agent.deny' => ['sqlmap']]);

        $response = $this->postJson('/shieldon/api/components/trial', [
            'ip' => '192.0.2.10',
            'method' => 'GET',
            'path' => '/',
            'user_agent' => 'sqlmap/1.8',
            'headers' => ['Accept' => 'text/html'],
        ])->assertOk();

        expect($response->json('verdict'))->toBe(['action' => 'deny', 'reason' => 'user_agent_denied', 'detail' => 'sqlmap', 'ban' => null])
            ->and($response->json('stage'))->toBe('user_agent')
            ->and($response->json('skipped'))->toBe(['rule_list', 'trusted_bots'])
            ->and(array_column($response->json('steps'), 'outcome', 'stage'))->toMatchArray([
                'ip' => 'passed',
                'rule_list' => 'skipped',
                'user_agent' => 'decided',
                'frequency' => 'not_reached',
                'rdns' => 'off',
            ]);
    });

    it('tries the order being edited', function () {
        $component = $this->components->add(Component::fromArray(componentInput(['action' => 'challenge'])));
        $stage = 'component:'.$component->id;

        $response = $this->postJson('/shieldon/api/components/trial', [
            'ip' => '2001:db8::1',
            'path' => '/admin',
            'order' => [$stage, ...array_values(array_diff(array_keys(pipelineSwitches($this)), [$stage]))],
            'disabled' => [],
        ])->assertOk();

        expect($response->json('stage'))->toBe($stage)
            ->and($response->json('verdict'))->toBe(['action' => 'challenge', 'reason' => 'custom_rule', 'detail' => 'Block the admin area', 'ban' => null])
            ->and($this->settings->all())->toBe([]);
    });

    it('refuses a request it cannot try', function (array $body, string $field) {
        $this->postJson('/shieldon/api/components/trial', $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    })->with([
        'no address' => [[], 'ip'],
        'an address that is not one' => [['ip' => 'example.com'], 'ip'],
        'a method not known' => [['ip' => '192.0.2.1', 'method' => 'BREW'], 'method'],
        'a path without a slash' => [['ip' => '192.0.2.1', 'path' => 'admin'], 'path'],
        'a header name with a space' => [['ip' => '192.0.2.1', 'headers' => ['X Key' => 'a']], 'headers'],
        'a header list' => [['ip' => '192.0.2.1', 'headers' => ['a']], 'headers'],
        'an order missing stages' => [['ip' => '192.0.2.1', 'order' => ['ip'], 'disabled' => []], 'order'],
    ]);
});

describe('the components\' store', function () {
    it('reads the table once and keeps the list in the cache, which a change writes over', function () {
        $store = app(ComponentRepository::class);
        $store->add(Component::fromArray(componentInput()));
        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += str_contains($query->sql, 'shieldon_components') ? 1 : 0;
        });

        expect($store->all())->toHaveCount(1)
            ->and($store->all())->toHaveCount(1)
            ->and($reads)->toBe(0);

        Cache::forget(ComponentStore::CACHE_KEY);
        $store->all();
        $store->all();

        expect($reads)->toBe(1);
    });

    it('refuses a row edited by hand that does not fit, naming it', function () {
        DB::table('shieldon_components')->insert(['name' => 'Hand made', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => '[{"field":"path","operator":"regex","value":"/a"}]', 'created_at' => 0, 'updated_at' => 0]);
        Cache::forget(ComponentStore::CACHE_KEY);

        app(ComponentRepository::class)->all();
    })->throws(InvalidComponent::class, 'components table does not fit');

    it('is not read by a request while no component is switched on', function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        app(ComponentRepository::class)->add(Component::fromArray(componentInput()));
        Cache::forget(ComponentStore::CACHE_KEY);
        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += str_contains($query->sql, 'shieldon_components') ? 1 : 0;
        });

        $this->get('/page')->assertOk();

        expect($reads)->toBe(0);
    });

    it('fails the request closed while the components cannot be read', function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        $component = app(ComponentRepository::class)->add(Component::fromArray(componentInput()));
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:'.$component->id]]);
        DB::statement('DROP TABLE shieldon_components');
        Cache::forget(ComponentStore::CACHE_KEY);

        $this->get('/page')->assertServerError();
    });
});

describe('a stage switched off', function () {
    it('is never built', function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        app()->bind(RdnsRule::class, fn () => throw new LogicException('An off stage was built.'));

        $this->withoutExceptionHandling()->get('/page')->assertOk();
    });

    it('runs once the Rule components page switches it on, in its place', function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        app()->bind(RdnsRule::class, fn () => throw new LogicException('The stage was built.'));
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['rdns']]);

        $this->withoutExceptionHandling()->get('/page');
    })->throws(LogicException::class, 'The stage was built.');
});

describe('a path component', function () {
    it('cannot be walked around by spelling the path another way', function (string $path) {
        Route::middleware('shieldon')->any('{any}', fn () => 'page')->where('any', '.*');
        $component = app(ComponentRepository::class)->add(Component::fromArray(componentInput()));
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:'.$component->id]]);

        $this->get($path)->assertForbidden();
        freshFirewall();
        $this->get('/administrator')->assertOk();
    })->with([
        'percent-encoded' => ['/%61dmin/users'],
        // A full URL: the test client trims a path's leading "/".
        'doubled slashes' => ['http://localhost//admin/users'],
        'a dot segment' => ['/x/../admin'],
        'a trailing slash' => ['/admin/'],
    ]);

    it('lets a path in through an allow only as both the router and the resolved path read it', function (string $path, int $status) {
        Route::middleware('shieldon')->any('{any}', fn () => 'page')->where('any', '.*');
        $allow = app(ComponentRepository::class)->add(Component::fromArray(componentInput([
            'name' => 'Webhooks',
            'action' => 'allow',
            'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/webhooks']],
        ])));
        $deny = app(ComponentRepository::class)->add(Component::fromArray(componentInput([
            'name' => 'Everything else',
            'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/']],
        ])));
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:'.$allow->id, 'component:'.$deny->id]]);

        $this->post($path)->assertStatus($status);
    })->with([
        'its own path' => ['/webhooks/github', 200],
        'the path itself' => ['/webhooks', 200],
        'a trailing slash' => ['/webhooks/', 200],
        'trailing slashes' => ['http://localhost/webhooks//', 200],
        'a dot segment inside it' => ['/webhooks/./github', 200],
        'a leading //' => ['http://localhost//webhooks', 403],
        'an encoded trailing /' => ['/webhooks%2F', 403],
        'an encoded leading /' => ['/%2Fwebhooks', 403],
        'borrowed through ..' => ['/x/../webhooks', 403],
        'left through ..' => ['/webhooks/../admin', 403],
    ]);

    it('keeps a negated path from being dodged', function () {
        Route::middleware('shieldon')->any('{any}', fn () => 'page')->where('any', '.*');
        $component = app(ComponentRepository::class)->add(Component::fromArray(componentInput([
            'name' => 'Writes outside the API',
            'conditions' => [
                ['field' => 'method', 'operator' => 'equals', 'value' => 'POST'],
                ['field' => 'path', 'operator' => 'prefix', 'value' => '/api', 'negate' => true],
            ],
        ])));
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:'.$component->id]]);

        $this->post('/login/../api')->assertForbidden();
        freshFirewall();
        $this->post('/api/orders')->assertOk();
    });
});

describe('a stored component that does not fit', function () {
    beforeEach(function () {
        Route::middleware('shieldon')->get('/page', fn () => 'page');
        $this->good = app(ComponentRepository::class)->add(Component::fromArray(componentInput()));
        DB::table('shieldon_components')->insert(['id' => 50, 'name' => 'Hand made', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => '[{"field":"path","operator":"regex","value":"/a"}]', 'created_at' => 0, 'updated_at' => 0]);
        app(ComponentStore::class)->refresh();
    });

    it('is listed on the page, which an administrator can delete it from', function () {
        componentsSignIn($this);
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:50']]);

        $response = $this->getJson('/shieldon/api/components')->assertOk();

        expect($response->json('broken'))->toBe([['id' => 50, 'stage' => 'component:50', 'message' => 'Component 50 in the components table does not fit: Choose how the condition compares.', 'enabled' => true]])
            ->and($response->json('unknown'))->toBe([])
            ->and(array_column($response->json('components'), 'id'))->toBe([$this->good->id]);

        $this->putJson('/shieldon/api/components/50', componentInput())->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->deleteJson('/shieldon/api/components/50')->assertNoContent();

        expect($this->getJson('/shieldon/api/components')->json('broken'))->toBe([])
            ->and($this->settings->all())->toBe([])
            ->and(componentAudit()[0]->target)->toBe('component:50')
            ->and(componentAudit()[0]->before)->toMatchArray(['id' => 50]);
    });

    it('fails a request closed while it is switched on', function () {
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:50']]);

        $this->get('/page')->assertServerError();
    });

    it('is never built while it is switched off: only the components switched on are', function () {
        app(SettingsRepository::class)->put(['pipeline.enabled' => ['component:'.$this->good->id]]);

        // The broken one is switched off, so this request never builds it.
        $this->get('/page')->assertOk();
    });

    it('is built once per process and version of the rows', function () {
        $store = app(ComponentRepository::class);

        $first = $store->only([(int) $this->good->id])[0];
        $version = $store->version();

        expect($store->only([(int) $this->good->id])[0])->toBe($first)
            ->and($store->count())->toBe(2)
            ->and($store->survey()[1])->toHaveKey(50)
            ->and($store->only([999]))->toBe([]);

        ComponentStore::forgetBuilt();

        expect($store->only([(int) $this->good->id])[0])->not->toBe($first)->toEqual($first);

        $store->update(Component::fromArray(componentInput(['name' => 'Renamed']), (int) $this->good->id));

        expect($store->find((int) $this->good->id)?->name)->toBe('Renamed')
            ->and($store->version())->not->toBe($version);
    });
});

describe('the dry run\'s user agent', function () {
    it('is read from a User-Agent header when the field is empty', function () {
        componentsSignIn($this);
        $this->settings->put(['rules.user_agent.deny' => ['sqlmap']]);

        $this->postJson('/shieldon/api/components/trial', ['ip' => '192.0.2.10', 'headers' => ['User-Agent' => 'sqlmap/1.8']])
            ->assertOk()
            ->assertJsonPath('stage', 'user_agent');

        // The field wins over the header.
        $this->postJson('/shieldon/api/components/trial', ['ip' => '192.0.2.10', 'user_agent' => 'Mozilla/5.0', 'headers' => ['User-Agent' => 'sqlmap/1.8']])
            ->assertOk()
            ->assertJsonPath('stage', null);
    });
});
