<?php

declare(strict_types=1);

use Shieldon\Core\Actions\ArrangePipeline;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Enums\OrderProblem;
use Shieldon\Core\Events\SettingsUpdated;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Pipeline\PipelineRefused;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Core\Storage\InMemorySettingsRepository;
use Shieldon\Tests\Core\Fakes\Pipelines;
use Shieldon\Tests\Core\Fakes\RecordingDispatcher;

beforeEach(function () {
    $this->store = new InMemorySettingsRepository;
    $this->events = new RecordingDispatcher;
    $this->arrange = new ArrangePipeline(new UpdateSettings($this->store, SettingsSchema::defaults(), [], $this->events));
    $this->layout = Pipelines::layout([IpRule::class, RuleListRule::class, FrequencyFilter::class]);
});

it('stores the order and the stages switched against the configuration, and returns the warnings', function () {
    $order = ['rule_list', 'ip', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'frequency', 'session_limit', 'cookie', 'referer', 'multi_session'];
    $off = ['trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session'];

    [$layout, $findings] = ($this->arrange)($this->layout, $order, $off, true);

    expect($layout->ids())->toBe($order)
        ->and($this->store->all())->toEqual(['pipeline.order' => $order, 'pipeline.enabled' => ['session_limit'], 'pipeline.disabled' => ['frequency']])
        ->and(array_map(static fn ($finding): OrderProblem => $finding->problem, $findings))->toBe([OrderProblem::BansOverAllowList, OrderProblem::SessionLimitUnguarded])
        ->and($this->events->events)->toEqual([new SettingsUpdated(['pipeline.order', 'pipeline.enabled', 'pipeline.disabled'], [])]);
});

it('forgets what is the configuration\'s again', function () {
    ($this->arrange)($this->layout, ['rule_list', ...array_values(array_diff($this->layout->ids(), ['rule_list']))], ['frequency']);
    [$layout] = ($this->arrange)($this->layout, $this->layout->ids(), array_values(array_diff($this->layout->ids(), ['ip', 'rule_list', 'frequency'])));

    expect($this->store->all())->toBe([])
        ->and($layout->stored)->toBeFalse();
});

it('refuses an order with an error, storing nothing', function () {
    $order = ['frequency', ...array_values(array_diff($this->layout->ids(), ['frequency']))];

    try {
        ($this->arrange)($this->layout, $order, []);
        $this->fail('The order was stored.');
    } catch (PipelineRefused $e) {
        expect($e->findings[0]->problem)->toBe(OrderProblem::AllowAfterFilter)
            ->and($e->getMessage())->toContain('allow_after_filter (ip)');
    }

    expect($this->store->all())->toBe([]);
});

it('refuses an order that does not name every stage once', function () {
    ($this->arrange)($this->layout, ['ip'], []);
})->throws(InvalidArgumentException::class, 'every stage');
