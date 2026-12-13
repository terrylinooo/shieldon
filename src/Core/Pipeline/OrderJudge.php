<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\OrderProblem;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Enums\StageSource;

/**
 * Judges an order of the pipeline before it is stored, so the Rule
 * components page refuses an order that breaks a promise and warns of
 * one that is merely questionable. Only the stages switched on count.
 * A stage that does not describe itself is never judged: nothing is
 * known of it.
 *
 * Generic rules, from what each stage says it does (its
 * StageDescription: kind, verdicts, cost), whoever wrote it:
 *
 * - AllowAfterFilter (error) / CustomAllowAfterFilter (warning): a stage
 *   that can allow after a filter. An error for Shieldon's own stages, a
 *   warning for a component or an app stage, which may mean it.
 * - DenyAfterFilter (warning): a stage that denies or challenges, not a
 *   filter and not one that allows, after a filter.
 * - CostlyBeforeCheap (warning): a stage that looks up DNS and does not
 *   allow before a stage checked in memory that denies.
 * - NothingEnabled (warning): every stage switched off.
 *
 * Rules on Shieldon's stages by id (BuiltinStages), each about what an
 * administrator expects of them:
 *
 * - ManualRulesShadowed (error): rule_list after a stage that denies or
 *   challenges (not a filter), other than ip.
 * - BansSkipped (error) / CustomBansSkipped (warning): a stage that can
 *   allow, other than ip, before rule_list: who it lets in skips the
 *   manual and temporary bans. An error for Shieldon's own (the trusted
 *   crawlers), a warning for a component or an app stage.
 * - AllowListShadowed (error): ip after a stage that denies or
 *   challenges (not a filter), other than rule_list.
 * - BansOverAllowList (warning): rule_list before ip.
 * - CustomAllowBeforeIp (warning): a component or an app stage that can
 *   allow before ip: who it lets in skips the IP deny list.
 * - CrawlersBlocked (warning): a stage that denies or challenges (not a
 *   filter), other than ip, rule_list and a stage that asks for bans,
 *   before trusted_bots.
 * - BanBeforeAllow (warning): a stage that asks for bans
 *   (StageDescription::$bans, such as honeypot and probes) before a stage that can
 *   allow, other than ip and rule_list (which find AllowListShadowed and
 *   ManualRulesShadowed): who that stage lets in is banned instead. It
 *   stands for CrawlersBlocked too.
 * - SessionLimitUnguarded (warning): session_limit without frequency
 *   before it.
 * - StoredRulesOff (warning): rule_list switched off while temporary
 *   bans are on.
 *
 * The warnings that loosen the firewall (CustomBansSkipped,
 * CustomAllowBeforeIp, StoredRulesOff, NothingEnabled) are let through
 * only with a recent password confirmation
 * (OrderProblem::needsConfirmation()).
 */
final readonly class OrderJudge
{
    /**
     * @param  bool  $temporaryBans  Whether challenged visitors are banned for a while (bans.temporary_seconds is set).
     * @return list<OrderFinding> Errors first, then warnings, each in pipeline order.
     */
    public function judge(PipelineLayout $layout, bool $temporaryBans = false): array
    {
        $enabled = $layout->enabled();
        $position = [];

        foreach ($enabled as $index => $entry) {
            $position[$entry->id()] = $index;
        }

        $findings = $enabled === [] ? [new OrderFinding(OrderProblem::NothingEnabled)] : [];
        $filter = null;
        $frequency = false;

        foreach ($enabled as $index => $entry) {
            $stage = $entry->stage;
            $id = $entry->id();
            $custom = $entry->source !== StageSource::Builtin;
            $allows = $stage->can(Action::Allow);
            $blocker = $stage->kind !== StageKind::Filter && $stage->blocks();

            if ($filter !== null && $allows) {
                $findings[] = new OrderFinding($custom ? OrderProblem::CustomAllowAfterFilter : OrderProblem::AllowAfterFilter, $id, $filter);
            } elseif ($filter !== null && $blocker) {
                $findings[] = new OrderFinding(OrderProblem::DenyAfterFilter, $id, $filter);
            }

            $beforeRuleList = $index < ($position[BuiltinStages::RULE_LIST] ?? -1);

            if ($allows && $id !== BuiltinStages::IP && $beforeRuleList) {
                $findings[] = new OrderFinding($custom ? OrderProblem::CustomBansSkipped : OrderProblem::BansSkipped, $id, BuiltinStages::RULE_LIST);
            }

            if ($allows && $custom && $index < ($position[BuiltinStages::IP] ?? -1)) {
                $findings[] = new OrderFinding(OrderProblem::CustomAllowBeforeIp, $id, BuiltinStages::IP);
            }

            if ($blocker && ! $allows && ! $stage->bans && ! in_array($id, [BuiltinStages::IP, BuiltinStages::RULE_LIST], true)
                && $index < ($position[BuiltinStages::TRUSTED_BOTS] ?? -1)) {
                $findings[] = new OrderFinding(OrderProblem::CrawlersBlocked, $id, BuiltinStages::TRUSTED_BOTS);
            }

            if ($stage->bans && ($allowing = $this->allowAfter($enabled, $index)) !== null) {
                $findings[] = new OrderFinding(OrderProblem::BanBeforeAllow, $id, $allowing);
            }

            if ($id === BuiltinStages::RULE_LIST && ($before = $this->blockerBefore($enabled, $index, BuiltinStages::IP)) !== null) {
                $findings[] = new OrderFinding(OrderProblem::ManualRulesShadowed, $id, $before);
            }

            if ($id === BuiltinStages::RULE_LIST && $index < ($position[BuiltinStages::IP] ?? -1)) {
                $findings[] = new OrderFinding(OrderProblem::BansOverAllowList, $id, BuiltinStages::IP);
            }

            if ($id === BuiltinStages::IP && ($before = $this->blockerBefore($enabled, $index, BuiltinStages::RULE_LIST)) !== null) {
                $findings[] = new OrderFinding(OrderProblem::AllowListShadowed, $id, $before);
            }

            if ($stage->cost === StageCost::Dns && ! $allows && ($cheaper = $this->cheapDenyAfter($enabled, $index)) !== null) {
                $findings[] = new OrderFinding(OrderProblem::CostlyBeforeCheap, $id, $cheaper);
            }

            if ($id === BuiltinStages::SESSION_LIMIT && ! $frequency) {
                $findings[] = new OrderFinding(OrderProblem::SessionLimitUnguarded, $id, BuiltinStages::FREQUENCY);
            }

            $frequency = $frequency || $id === BuiltinStages::FREQUENCY;

            if ($filter === null && $stage->kind === StageKind::Filter) {
                $filter = $id;
            }
        }

        if ($temporaryBans && $layout->find(BuiltinStages::RULE_LIST) !== null && ! $layout->isEnabled(BuiltinStages::RULE_LIST)) {
            $findings[] = new OrderFinding(OrderProblem::StoredRulesOff, BuiltinStages::RULE_LIST);
        }

        return [
            ...array_filter($findings, static fn (OrderFinding $finding): bool => $finding->isError()),
            ...array_filter($findings, static fn (OrderFinding $finding): bool => ! $finding->isError()),
        ];
    }

    /**
     * The first stage before $index that denies or challenges and is not
     * a filter (filters are left to AllowAfterFilter), other than $except
     * and other than a stage that can allow (left to BansSkipped).
     *
     * @param  list<PipelineEntry>  $enabled
     */
    private function blockerBefore(array $enabled, int $index, string $except): ?string
    {
        foreach (array_slice($enabled, 0, $index) as $entry) {
            if ($entry->id() !== $except && $entry->stage->kind !== StageKind::Filter && $entry->stage->blocks()
                && ! ($except === BuiltinStages::IP && $entry->stage->can(Action::Allow))) {
                return $entry->id();
            }
        }

        return null;
    }

    /**
     * The first stage after $index that can allow, other than ip and
     * rule_list.
     *
     * @param  list<PipelineEntry>  $enabled
     */
    private function allowAfter(array $enabled, int $index): ?string
    {
        foreach (array_slice($enabled, $index + 1) as $entry) {
            if ($entry->stage->can(Action::Allow) && ! in_array($entry->id(), [BuiltinStages::IP, BuiltinStages::RULE_LIST], true)) {
                return $entry->id();
            }
        }

        return null;
    }

    /**
     * The first stage after $index that is checked in memory and denies.
     *
     * @param  list<PipelineEntry>  $enabled
     */
    private function cheapDenyAfter(array $enabled, int $index): ?string
    {
        foreach (array_slice($enabled, $index + 1) as $entry) {
            if ($entry->stage->cost === StageCost::Memory && $entry->stage->kind !== StageKind::Filter && $entry->stage->can(Action::Deny)) {
                return $entry->id();
            }
        }

        return null;
    }
}
