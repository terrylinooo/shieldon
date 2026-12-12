<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What a component built in the panel does with a request that matches it.
 */
enum ComponentAction: string
{
    /** Let it through, skipping every later stage. */
    case Allow = 'allow';

    /** Refuse it. */
    case Deny = 'deny';

    /** Show the CAPTCHA (and ban the address for a while, as any challenge does). */
    case Challenge = 'challenge';

    public function verdict(): Action
    {
        return match ($this) {
            self::Allow => Action::Allow,
            self::Deny => Action::Deny,
            self::Challenge => Action::Challenge,
        };
    }
}
