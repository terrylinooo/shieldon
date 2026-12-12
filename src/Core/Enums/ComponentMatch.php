<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Whether a component built in the panel needs every condition to hold, or one.
 */
enum ComponentMatch: string
{
    case All = 'all';

    case Any = 'any';
}
