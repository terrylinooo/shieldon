<?php

declare(strict_types=1);

use Shieldon\Core\Components\Component;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\FindingSeverity;
use Shieldon\Core\Enums\OrderProblem;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Filters\SessionLimitFilter;
use Shieldon\Core\Inspection\Rules\HeaderRule;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RdnsRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Pipeline\OrderFinding;
use Shieldon\Core\Pipeline\OrderJudge;
use Shieldon\Tests\Core\Fakes\Pipelines;

/**
 * The findings when only $stages are on, in that order: classes and
 * descriptions are configured, components built in the panel.
 *
 * @param  list<class-string|StageDescription|Component>  $stages
 * @return list<array{string, string|null, string|null}>
 */
function judged(array $stages, bool $temporaryBans = false): array
{
    $components = array_values(array_filter($stages, static fn ($stage): bool => $stage instanceof Component));
    $configured = array_values(array_filter($stages, static fn ($stage): bool => ! $stage instanceof Component));
    $layout = Pipelines::layout($configured, $components);
    $on = array_map(static fn ($stage): string => match (true) {
        $stage instanceof Component => $stage->stageId(),
        $stage instanceof StageDescription => $stage->id,
        default => Pipelines::entry($stage)->id(),
    }, $stages);
    $off = array_values(array_diff($layout->ids(), $on));

    return array_map(
        static fn (OrderFinding $finding): array => [$finding->problem->value, $finding->stage, $finding->other],
        (new OrderJudge)->judge($layout->rearranged([...$on, ...$off], $off), $temporaryBans),
    );
}

it('finds nothing wrong with the default order', function () {
    $layout = Pipelines::layout([IpRule::class, RuleListRule::class, TrustedBotRule::class, UserAgentRule::class, HeaderRule::class, FrequencyFilter::class]);

    expect((new OrderJudge)->judge($layout, true))->toBe([]);
});

it('refuses a stage that allows after a filter', function (string $class, string $id) {
    expect(judged([FrequencyFilter::class, $class]))->toContain(['allow_after_filter', $id, 'frequency']);
})->with([
    'the IP rule' => [IpRule::class, 'ip'],
    'the stored rules' => [RuleListRule::class, 'rule_list'],
    'trusted crawlers' => [TrustedBotRule::class, 'trusted_bots'],
]);

it('only warns of a component or an app stage that allows after a filter, which may be meant', function () {
    $allow = new StageDescription('app.partners', 'Partners', kind: StageKind::Rule, verdicts: [Action::Allow], cost: StageCost::Memory);

    // Count everyone, let the API past the cookie check, then check the cookie.
    expect(judged([FrequencyFilter::class, Pipelines::component(4, ComponentAction::Allow), CookieFilter::class]))
        ->toBe([['custom_allow_after_filter', 'component:4', 'frequency']])
        ->and(judged([FrequencyFilter::class, $allow]))->toBe([['custom_allow_after_filter', 'app.partners', 'frequency']])
        ->and(OrderProblem::CustomAllowAfterFilter->severity())->toBe(FindingSeverity::Warning);
});

it('refuses the stored rules after a rule that blocks, other than the IP rule', function () {
    expect(judged([IpRule::class, UserAgentRule::class, RuleListRule::class]))->toBe([['manual_rules_shadowed', 'rule_list', 'user_agent']])
        ->and(judged([IpRule::class, Pipelines::component(2), RuleListRule::class]))->toBe([['manual_rules_shadowed', 'rule_list', 'component:2']])
        ->and(judged([IpRule::class, RuleListRule::class]))->toBe([]);
});

it('refuses a built-in stage that allows before the stored rules, which lets banned addresses in', function () {
    expect(judged([TrustedBotRule::class, RuleListRule::class]))->toBe([['bans_skipped', 'trusted_bots', 'rule_list']]);
});

it('warns of a component or an app stage that allows before the stored rules', function () {
    $allow = new StageDescription('app.partners', 'Partners', kind: StageKind::Rule, verdicts: [Action::Allow], cost: StageCost::Memory);

    expect(judged([IpRule::class, Pipelines::component(1, ComponentAction::Allow), RuleListRule::class]))->toBe([['custom_bans_skipped', 'component:1', 'rule_list']])
        ->and(judged([IpRule::class, $allow, RuleListRule::class]))->toBe([['custom_bans_skipped', 'app.partners', 'rule_list']])
        ->and(judged([IpRule::class, RuleListRule::class, Pipelines::component(1, ComponentAction::Allow)]))->toBe([]);
});

it('warns of a component or an app stage that allows before the IP rule, which skips its deny list', function () {
    expect(judged([Pipelines::component(1, ComponentAction::Allow), IpRule::class]))->toBe([['custom_allow_before_ip', 'component:1', 'ip']]);
});

it('refuses the IP rule after a rule that blocks, other than the stored rules', function () {
    expect(judged([HeaderRule::class, IpRule::class]))->toBe([['allow_list_shadowed', 'ip', 'header']]);
});

it('warns of the stored rules before the IP rule, where a ban wins over the allow list', function () {
    expect(judged([RuleListRule::class, IpRule::class]))->toBe([['bans_over_allow_list', 'rule_list', 'ip']]);
});

it('warns of a stage that blocks before the trusted crawlers', function () {
    expect(judged([IpRule::class, RuleListRule::class, UserAgentRule::class, Pipelines::component(3, ComponentAction::Challenge), TrustedBotRule::class]))->toBe([
        ['crawlers_blocked', 'user_agent', 'trusted_bots'],
        ['crawlers_blocked', 'component:3', 'trusted_bots'],
    ])
        ->and(judged([IpRule::class, RuleListRule::class, TrustedBotRule::class, UserAgentRule::class]))->toBe([]);
});

it('warns of a stage that denies or challenges after a filter', function () {
    expect(judged([IpRule::class, FrequencyFilter::class, Pipelines::component(2)]))->toBe([['deny_after_filter', 'component:2', 'frequency']])
        ->and(judged([IpRule::class, FrequencyFilter::class, Pipelines::component(2, ComponentAction::Challenge)]))->toBe([['deny_after_filter', 'component:2', 'frequency']]);
});

it('warns of a DNS rule before a cheaper rule that denies', function () {
    expect(judged([RdnsRule::class, UserAgentRule::class]))->toBe([['costly_before_cheap', 'rdns', 'user_agent']])
        ->and(judged([UserAgentRule::class, RdnsRule::class]))->toBe([])
        // The crawler rule allows, so it belongs early whatever it costs.
        ->and(judged([TrustedBotRule::class, UserAgentRule::class]))->toBe([]);
});

it('warns of the online limit without the frequency filter before it', function () {
    expect(judged([SessionLimitFilter::class, FrequencyFilter::class]))->toBe([['session_limit_unguarded', 'session_limit', 'frequency']])
        ->and(judged([FrequencyFilter::class, SessionLimitFilter::class]))->toBe([]);
});

it('warns when the stored rules are off while temporary bans are on', function () {
    expect(judged([IpRule::class], true))->toBe([['stored_rules_off', 'rule_list', null]])
        ->and(judged([IpRule::class]))->toBe([]);
});

it('asks for a confirmation only for an order that opens the site up', function () {
    expect(array_values(array_filter(OrderProblem::cases(), static fn (OrderProblem $problem): bool => $problem->needsConfirmation())))
        ->toBe([OrderProblem::CustomBansSkipped, OrderProblem::CustomAllowBeforeIp, OrderProblem::StoredRulesOff, OrderProblem::NothingEnabled]);
});

it('warns when every stage is off', function () {
    $layout = Pipelines::layout([IpRule::class]);
    $off = $layout->rearranged($layout->ids(), $layout->ids());

    expect((new OrderJudge)->judge($off))->toEqual([new OrderFinding(OrderProblem::NothingEnabled)]);
});

it('judges an app stage by what it says it does, and leaves a plain one alone', function () {
    $counter = new StageDescription('quota', 'Quota', kind: StageKind::Filter, verdicts: [Action::Challenge], cost: StageCost::Counters);

    expect(judged([$counter, IpRule::class]))->toBe([['allow_after_filter', 'ip', 'quota']])
        ->and(judged([stdClass::class, IpRule::class]))->toBe([]);
});

it('lists errors before warnings', function () {
    expect(judged([FrequencyFilter::class, UserAgentRule::class, IpRule::class]))->toBe([
        ['allow_after_filter', 'ip', 'frequency'],
        ['allow_list_shadowed', 'ip', 'user_agent'],
        ['deny_after_filter', 'user_agent', 'frequency'],
    ])
        ->and(OrderProblem::AllowListShadowed->severity())->toBe(FindingSeverity::Error)
        ->and(OrderProblem::DenyAfterFilter->severity())->toBe(FindingSeverity::Warning)
        ->and((new OrderFinding(OrderProblem::CostlyBeforeCheap))->isError())->toBeFalse();
});

it('only judges the stages that are on', function () {
    // The frequency filter comes first but is off.
    $layout = Pipelines::layout([IpRule::class, FrequencyFilter::class]);
    $off = array_values(array_diff($layout->ids(), ['ip']));

    expect((new OrderJudge)->judge($layout->rearranged(['frequency', 'ip', ...array_diff($off, ['frequency'])], $off)))->toBe([]);
});
