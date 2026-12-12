<?php

declare(strict_types=1);

use Shieldon\Core\Components\ComponentStage;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\TrialOutcome;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineTrial;
use Shieldon\Core\Pipeline\TrialStep;
use Shieldon\Tests\Core\Fakes\Pipelines;

beforeEach(function () {
    $this->built = [];
    $this->trial = new PipelineTrial(function (PipelineEntry $entry): Stage {
        $this->built[] = $entry->id();

        return match (true) {
            $entry->component !== null => new ComponentStage($entry->component),
            $entry->class === IpRule::class => new IpRule(deny: ['203.0.113.0/24']),
            default => new UserAgentRule(['curl']),
        };
    });
});

/**
 * @param  list<TrialStep>  $steps
 * @return array<string, string>
 */
function outcomes(array $steps): array
{
    $outcomes = [];

    foreach ($steps as $step) {
        $outcomes[$step->stage] = $step->outcome->value;
    }

    return $outcomes;
}

it('runs only the stages checked in memory, and says which decided', function () {
    $layout = Pipelines::layout([IpRule::class, RuleListRule::class, UserAgentRule::class, FrequencyFilter::class], [Pipelines::component(1)]);
    $layout = $layout->rearranged($layout->ids(), ['rdns', 'cookie', 'referer', 'multi_session', 'session_limit']);

    $result = $this->trial->run($layout, new Visitor('198.51.100.7', 'curl/8.0', path: '/admin/users'));

    expect($result['verdict']->action)->toBe(Action::Deny)
        ->and($result['verdict']->reason)->toBe(Reason::UserAgentDenied)
        ->and($result['stage'])->toBe('user_agent')
        ->and($result['skipped'])->toBe(['rule_list', 'trusted_bots'])
        ->and(outcomes($result['steps']))->toBe([
            'ip' => 'passed',
            'rule_list' => 'skipped',
            'trusted_bots' => 'skipped',
            'user_agent' => 'decided',
            'header' => 'not_reached',
            'rdns' => 'off',
            'component:1' => 'not_reached',
            'frequency' => 'not_reached',
            'cookie' => 'off',
            'referer' => 'off',
            'multi_session' => 'off',
            'session_limit' => 'off',
        ])
        ->and($this->built)->toBe(['ip', 'user_agent']);
});

it('lets a request every stage passes through', function () {
    $layout = Pipelines::layout([IpRule::class], [Pipelines::component(2, ComponentAction::Allow)]);

    $result = $this->trial->run($layout, new Visitor('198.51.100.7', 'Mozilla/5.0', path: '/'));

    expect($result['verdict']->isAllowed())->toBeTrue()
        ->and($result['verdict']->reason)->toBeNull()
        ->and($result['stage'])->toBeNull()
        ->and(outcomes($result['steps'])['component:2'])->toBe(TrialOutcome::Off->value);
});

it('shows a component deciding with its name', function () {
    $layout = Pipelines::layout([], [Pipelines::component(5, ComponentAction::Challenge, 'Admin area')], order: ['component:5'], enabled: ['component:5']);
    $result = $this->trial->run($layout, new Visitor('198.51.100.7', path: '/admin'));

    expect($result['stage'])->toBe('component:5')
        ->and($result['verdict']->action)->toBe(Action::Challenge)
        ->and($result['verdict']->detail)->toBe('Admin area')
        ->and(array_values(array_filter($result['steps'], static fn (TrialStep $step): bool => $step->verdict !== null))[0]->verdict?->reason)
        ->toBe(Reason::CustomRule);
});
