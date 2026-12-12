<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What sort of stage of the inspection pipeline something is.
 */
enum StageKind: string
{
    /** Decides from what one request looks like: its address, headers, user agent, or a stored rule. */
    case Rule = 'rule';

    /** Counts requests per client over time and challenges or queues those over a limit. */
    case Filter = 'filter';

    /** An app's own stage, or a component built in the panel. */
    case Custom = 'custom';
}
