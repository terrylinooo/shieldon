<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Where a stage of the inspection pipeline comes from.
 */
enum StageSource: string
{
    /** One of Shieldon's own rules and filters. */
    case Builtin = 'builtin';

    /** A class of the app's own, listed in the configured stages. */
    case App = 'app';

    /** A component built in the panel from conditions (Components\Component). */
    case Panel = 'panel';
}
