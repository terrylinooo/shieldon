<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use Shieldon\Core\Inspection\DescribedStage;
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

/**
 * Shieldon's own stages, in the order they make sense in: the rules that
 * allow first, then the honeypot and the scanner probes (which ban, so
 * they wait for every stage that allows), the cheap rules that deny, the DNS rule, and the
 * filters. A built-in stage the configuration leaves out is still
 * offered on the Rule components page, switched off, at its place in this
 * order.
 */
final class BuiltinStages
{
    /** @var list<class-string<DescribedStage>> */
    public const CLASSES = [
        IpRule::class,
        RuleListRule::class,
        TrustedBotRule::class,
        HoneypotRule::class,
        ProbeRule::class,
        UserAgentRule::class,
        HeaderRule::class,
        RdnsRule::class,
        FrequencyFilter::class,
        CookieFilter::class,
        RefererFilter::class,
        MultiSessionFilter::class,
        SessionLimitFilter::class,
    ];

    /** The ids the order judge knows by name. */
    public const IP = 'ip';

    public const RULE_LIST = 'rule_list';

    public const TRUSTED_BOTS = 'trusted_bots';

    public const HONEYPOT = 'honeypot';

    public const PROBES = 'probes';

    public const FREQUENCY = 'frequency';

    public const SESSION_LIMIT = 'session_limit';

    public static function isBuiltin(string $class): bool
    {
        return in_array($class, self::CLASSES, true);
    }
}
