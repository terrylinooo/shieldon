<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What the order judge (Pipeline\OrderJudge) finds wrong with an order
 * of the inspection pipeline. A finding names the stage it is about and,
 * when another stage causes it, that one ("other").
 */
enum OrderProblem: string
{
    /**
     * One of Shieldon's stages that allow (the IP rule, the stored rules,
     * the trusted crawlers) runs after a filter: the visitors it would
     * let through are counted first, and challenged or queued when they
     * go over a limit. An allowed IP or a verified crawler must skip the
     * filters. Error.
     */
    case AllowAfterFilter = 'allow_after_filter';

    /**
     * A component or an app stage that allows runs after a filter: the
     * visitors it lets through are counted first. That can be meant
     * ("count everyone, then let /api/* past the cookie check"), so it is
     * a warning.
     */
    case CustomAllowAfterFilter = 'custom_allow_after_filter';

    /**
     * The stored rules (RuleListRule) run after a stage that denies or
     * challenges, other than the IP rule: an address an administrator
     * allowed can still be blocked. Only the IP rule may come first.
     * Error.
     */
    case ManualRulesShadowed = 'manual_rules_shadowed';

    /**
     * One of Shieldon's stages that allow, other than the IP rule (the
     * trusted crawlers), runs before the stored rules: the visitors it
     * lets in skip the manual bans and the temporary bans. Error.
     */
    case BansSkipped = 'bans_skipped';

    /**
     * A component or an app stage that allows runs before the stored
     * rules: the visitors it lets in skip the manual bans and the
     * temporary bans. Warning.
     */
    case CustomBansSkipped = 'custom_bans_skipped';

    /**
     * The IP rule runs after a stage that denies or challenges, other
     * than the stored rules: its allow list no longer wins. Error.
     */
    case AllowListShadowed = 'allow_list_shadowed';

    /**
     * The stored rules run before the IP rule: a temporary ban (or a
     * manual one) wins over the IP rule's allow list. Warning.
     */
    case BansOverAllowList = 'bans_over_allow_list';

    /**
     * A component or an app stage that allows runs before the IP rule:
     * the visitors it lets in skip the IP rule's deny list. Warning.
     */
    case CustomAllowBeforeIp = 'custom_allow_before_ip';

    /**
     * A stage that denies or challenges, other than the IP rule and the
     * stored rules (a header, user agent or reverse DNS rule, a
     * component), runs before the trusted crawlers: a real search engine
     * it matches is blocked before it is verified. Warning.
     */
    case CrawlersBlocked = 'crawlers_blocked';

    /**
     * A stage that asks for bans (StageDescription::$bans, such as the
     * honeypot) runs before a stage that can allow other than the IP
     * rule and the stored rules (which have errors of their own): the
     * trusted crawlers, a component or an app stage. A visitor that stage
     * would let in is banned instead, as by the honeypot when it requests
     * a decoy URL. Warning.
     */
    case BanBeforeAllow = 'ban_before_allow';

    /**
     * A stage that denies or challenges, not a filter, runs after a
     * filter: every visitor it would block is counted first, and may be
     * challenged or banned by the filter instead. Warning.
     */
    case DenyAfterFilter = 'deny_after_filter';

    /**
     * A dear stage (DNS lookups) runs before a cheaper one that denies:
     * the visitors the cheaper stage would deny cost a lookup first.
     * Warning.
     */
    case CostlyBeforeCheap = 'costly_before_cheap';

    /**
     * The online limit runs without the frequency filter in front of it:
     * a bot that drops its session cookie takes a seat per request and
     * can queue everyone else. Warning.
     */
    case SessionLimitUnguarded = 'session_limit_unguarded';

    /**
     * The stored rules are switched off while temporary bans are on: bans
     * are stored, and nothing acts on them, nor on manual allows and bans.
     * Warning.
     */
    case StoredRulesOff = 'stored_rules_off';

    /** Every stage is switched off: every visitor is let through. Warning. */
    case NothingEnabled = 'nothing_enabled';

    public function severity(): FindingSeverity
    {
        return match ($this) {
            self::AllowAfterFilter, self::ManualRulesShadowed, self::BansSkipped, self::AllowListShadowed => FindingSeverity::Error,
            default => FindingSeverity::Warning,
        };
    }

    /**
     * Whether an order with this finding loosens the firewall so much
     * that saving it needs a recent password confirmation: nothing runs,
     * nothing acts on the bans, or a component or an app stage lets
     * visitors past the bans (which a spoofed user agent or header can
     * claim) or past the IP deny list.
     */
    public function needsConfirmation(): bool
    {
        return in_array($this, [self::CustomBansSkipped, self::CustomAllowBeforeIp, self::StoredRulesOff, self::NothingEnabled], true);
    }
}
