<?php

declare(strict_types=1);

use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Enums\StageSource;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Tests\Core\Fakes\Pipelines;

const DEFAULT_STAGES = [IpRule::class, RuleListRule::class, TrustedBotRule::class, UserAgentRule::class, HeaderRule::class, FrequencyFilter::class];

/**
 * @return array<string, bool>
 */
function switches(PipelineLayout $layout): array
{
    $switches = [];

    foreach ($layout->entries as $entry) {
        $switches[$entry->id()] = $entry->enabled;
    }

    return $switches;
}

it('runs the configured stages in their order, and offers the other built-ins switched off at their place', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES);

    expect($layout->ids())->toBe([
        'ip', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit',
    ])
        ->and(array_map(static fn (PipelineEntry $entry): string => $entry->id(), $layout->enabled()))
        ->toBe(['ip', 'rule_list', 'trusted_bots', 'user_agent', 'header', 'frequency'])
        ->and($layout->stored)->toBeFalse()
        ->and($layout->differsFromDefault())->toBeFalse()
        ->and($layout->find('ip')?->source)->toBe(StageSource::Builtin)
        ->and($layout->find('ip')?->class)->toBe(IpRule::class);
});

it('keeps an unusual configured order, putting each left-out built-in after the built-in before it', function () {
    $layout = Pipelines::layout([FrequencyFilter::class, IpRule::class]);

    expect($layout->ids())->toBe([
        'frequency', 'cookie', 'referer', 'multi_session', 'session_limit', 'ip', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns',
    ]);
});

it('lists an app stage under its id when it describes itself, under its class otherwise', function () {
    $own = new StageDescription('geo', 'Countries', kind: StageKind::Rule);
    $layout = Pipelines::layout([IpRule::class, $own, stdClass::class, FrequencyFilter::class]);

    expect(array_slice($layout->ids(), 0, 4))->toBe(['ip', 'rule_list', 'trusted_bots', 'honeypot'])
        ->and($layout->find('geo')?->source)->toBe(StageSource::App)
        ->and($layout->find('stdClass')?->stage->described)->toBeFalse()
        ->and($layout->find('stdClass')?->stage->name)->toBe('stdClass')
        ->and($layout->isEnabled('geo'))->toBeTrue()
        ->and($layout->isEnabled('missing'))->toBeFalse();
});

it('runs a class listed twice once', function () {
    expect(Pipelines::layout([IpRule::class, IpRule::class])->ids())->toHaveCount(13);
});

it('puts new components before the first filter, switched off', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, [Pipelines::component(3), Pipelines::component(7)]);

    expect($layout->ids())->toBe([
        'ip', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'component:3', 'component:7', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit',
    ])
        ->and($layout->isEnabled('component:3'))->toBeFalse()
        ->and($layout->find('component:3')?->source)->toBe(StageSource::Panel);
});

it('puts components last when there is no filter at all', function () {
    $layout = PipelineLayout::arrange([Pipelines::entry(IpRule::class)], [], [
        new PipelineEntry(Pipelines::component(1)->describe(), StageSource::Panel, true, component: Pipelines::component(1)),
    ]);

    expect($layout->ids())->toBe(['ip', 'component:1']);
});

it('keeps a stored order and its switches', function () {
    $order = ['rule_list', 'ip', 'trusted_bots', 'honeypot', 'probes', 'component:3', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit'];
    $layout = Pipelines::layout(DEFAULT_STAGES, [Pipelines::component(3)], $order, ['header'], ['component:3']);

    expect($layout->ids())->toBe($order)
        ->and($layout->stored)->toBeTrue()
        ->and($layout->unknown)->toBe([])
        ->and($layout->differsFromDefault())->toBeTrue()
        ->and(switches($layout))->toMatchArray(['rule_list' => true, 'component:3' => true, 'header' => false, 'frequency' => true]);
});

it('puts a stage the stored order does not know after the stage before it in the default order, with its default switch', function () {
    // Stored before HeaderRule and the session limit were configured, and before component 9 was built.
    $order = ['ip', 'rule_list', 'trusted_bots', 'user_agent', 'frequency'];
    $layout = Pipelines::layout([...DEFAULT_STAGES, SessionLimitFilter::class], [Pipelines::component(9)], $order, []);

    expect($layout->ids())->toBe([
        'ip', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'component:9', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit',
    ])
        ->and(switches($layout))->toMatchArray(['header' => true, 'rdns' => false, 'component:9' => false, 'session_limit' => true]);
});

it('puts a new stage first when nothing before it in the default order is stored', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, order: ['frequency', 'rule_list']);

    expect($layout->ids())->toBe([
        'ip', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns',
    ]);
});

it('drops stages the stored order or switches name that are gone, and lists them', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, order: ['App\\Gone', 'ip', 'ip', 'component:4'], disabled: ['component:5', 'App\\Gone']);

    expect($layout->unknown)->toBe(['App\\Gone', 'component:4', 'component:5'])
        ->and($layout->ids())->not->toContain('App\\Gone')
        ->and($layout->ids())->toHaveCount(13);
});

it('switches a stage off from the stored switches even without a stored order', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, [Pipelines::component(2)], null, ['ip']);

    expect($layout->isEnabled('ip'))->toBeFalse()
        ->and($layout->stored)->toBeTrue()
        ->and($layout->moved())->toBeFalse()
        ->and($layout->overrides())->toBe(['enabled' => [], 'disabled' => ['ip']])
        ->and($layout->differsFromDefault())->toBeTrue();
});

it('lets a stage switched off win over the same stage switched on', function () {
    expect(Pipelines::layout(DEFAULT_STAGES, disabled: ['rdns'], enabled: ['rdns'])->isEnabled('rdns'))->toBeFalse();
});

it('follows the configuration after a save for every stage the page did not switch', function () {
    // Saved once with the default stages, moving the header rule up and switching the cookie filter on.
    $saved = Pipelines::layout(DEFAULT_STAGES);
    $order = $saved->ids();
    [$order[5], $order[6]] = [$order[6], $order[5]];
    $stored = $saved->rearranged($order, ['honeypot', 'probes', 'rdns', 'referer', 'multi_session', 'session_limit'])->toSettings()['values'];

    expect($stored)->toBe(['pipeline.order' => $order, 'pipeline.enabled' => ['cookie']]);

    // Then the configuration gains the session limit and loses the header and the user agent rules.
    $later = Pipelines::layout(
        [IpRule::class, RuleListRule::class, TrustedBotRule::class, FrequencyFilter::class, SessionLimitFilter::class],
        order: $stored['pipeline.order'],
        enabled: $stored['pipeline.enabled'],
    );

    expect($later->isEnabled('session_limit'))->toBeTrue()
        ->and($later->isEnabled('header'))->toBeFalse()
        ->and($later->isEnabled('user_agent'))->toBeFalse()
        ->and($later->isEnabled('cookie'))->toBeTrue()
        ->and(array_slice($later->ids(), 0, 7))->toBe(['ip', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'header', 'user_agent']);
});

it('keeps a switch the page made against the configuration when the configuration changes', function () {
    // The page switched the header rule off; the configuration still lists it, then lists it no more.
    $off = Pipelines::layout(DEFAULT_STAGES, disabled: ['header']);
    $gone = Pipelines::layout([IpRule::class, FrequencyFilter::class], disabled: ['header']);

    expect($off->isEnabled('header'))->toBeFalse()
        ->and($gone->isEnabled('header'))->toBeFalse()
        ->and($gone->overrides())->toBe(['enabled' => [], 'disabled' => []]);
});

it('stores nothing for an order and switches that are the configuration\'s', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, [Pipelines::component(3)]);
    $same = $layout->rearranged($layout->ids(), ['honeypot', 'probes', 'rdns', 'component:3', 'cookie', 'referer', 'multi_session', 'session_limit']);

    expect($same->stored)->toBeFalse()
        ->and($same->toSettings())->toBe(['values' => [], 'forget' => ['pipeline.order', 'pipeline.enabled', 'pipeline.disabled']]);
});

it('goes back to the configuration', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, [Pipelines::component(3)], ['frequency', 'ip'], ['ip'], ['component:3', 'App\\Gone']);
    $reset = $layout->reset();

    expect($layout->stored)->toBeTrue()
        ->and($layout->unknown)->toBe(['App\\Gone'])
        ->and($reset->stored)->toBeFalse()
        ->and($reset->unknown)->toBe([])
        ->and($reset->ids())->toBe($reset->defaults)
        ->and($reset->differsFromDefault())->toBeFalse();
});

it('rearranges every stage, and stores the whole order with the switches', function () {
    $layout = Pipelines::layout(DEFAULT_STAGES, [Pipelines::component(3, ComponentAction::Allow)]);
    $order = array_reverse($layout->ids());
    $next = $layout->rearranged($order, ['frequency']);

    expect($next->ids())->toBe($order)
        ->and($next->stored)->toBeTrue()
        ->and($next->moved())->toBeTrue()
        ->and($next->isEnabled('component:3'))->toBeTrue()
        ->and($next->isEnabled('rdns'))->toBeTrue()
        ->and($next->toSettings())->toBe(['values' => [
            'pipeline.order' => $order,
            'pipeline.enabled' => ['session_limit', 'multi_session', 'referer', 'cookie', 'component:3', 'rdns', 'probes', 'honeypot'],
            'pipeline.disabled' => ['frequency'],
        ], 'forget' => []])
        ->and($layout->rearranged($layout->ids(), ['honeypot', 'probes', 'rdns', 'cookie', 'referer', 'multi_session', 'session_limit', 'component:3'])->differsFromDefault())->toBeFalse();
});

it('refuses an order that does not name every stage once', function (array $order, array $disabled) {
    $layout = Pipelines::layout(DEFAULT_STAGES);

    $layout->rearranged($order === [] ? $layout->ids() : $order, $disabled);
})->with([
    'a stage missing' => [['ip'], []],
    'a stage twice' => [['ip', 'ip', 'rule_list', 'trusted_bots', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session'], []],
    'an unknown stage' => [['ip', 'rule_list', 'trusted_bots', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit', 'App\\Gone'], []],
    'not a string' => [['ip', 'rule_list', 'trusted_bots', 'user_agent', 'header', 'rdns', 'frequency', 'cookie', 'referer', 'multi_session', 3], []],
    'switching off a stage there is not' => [[], ['App\\Gone']],
    'a switch that is not a string' => [[], [false]],
])->throws(InvalidArgumentException::class);
